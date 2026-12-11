<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Tests\Modules\Admin\Controllers;

use Hirtz\Skeleton\Models\Trail;
use Hirtz\Skeleton\Models\User;
use Hirtz\Skeleton\Test\TestCase;
use Hirtz\Skeleton\Test\Traits\UserFixtureTrait;
use Yii;
use yii\rbac\Item;
use yii\web\ForbiddenHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class UserAuthControllerTest extends TestCase
{
    use UserFixtureTrait;

    public function testIndexMarksTheAssignedItems(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');
        $this->assignPermission($user->id, User::AUTH_USER_ASSIGN);

        $html = Yii::$app->runAction('admin/user-auth/index', ['id' => $user->id]);

        self::assertIsString($html);
        self::assertStringContainsString(User::AUTH_USER_ASSIGN, $html);

        // the assigned item offers the revoke route, the unassigned ones the assign route
        self::assertStringContainsString('user-auth/delete', $html);
        self::assertStringContainsString('user-auth/create', $html);
    }

    public function testAPermissionManagerIsLedToThePermissionsRatherThanTheAccount(): void
    {
        $this->loginWithAuthUpdateOnly();
        $user = $this->getUserFromFixture('disabled');

        $html = Yii::$app->runAction('admin/user-auth/index', ['id' => $user->id]);

        self::assertIsString($html);
        self::assertStringContainsString('<h1><a href="/admin/user-auth/index?id=' . $user->id . '">', $html);
        self::assertStringNotContainsString('/admin/user/update', $html);

        $html = Yii::$app->runAction('admin/user/index');

        self::assertIsString($html);
        self::assertStringContainsString('href="/admin/user-auth/index?id=' . $user->id . '"', $html);
        self::assertStringNotContainsString('/admin/user/update', $html);
        self::assertStringNotContainsString('/admin/auth/assign', $html);
    }

    public function testIndexIsForbiddenWithoutThePermission(): void
    {
        $this->getWebUser()->setIdentity($this->getUserFromFixture('admin'));
        $user = $this->getUserFromFixture('disabled');

        $this->expectException(ForbiddenHttpException::class);
        Yii::$app->runAction('admin/user-auth/index', ['id' => $user->id]);
    }

    public function testIndexOfAnUnknownUserIsNotFound(): void
    {
        $this->login();

        $this->expectException(NotFoundHttpException::class);
        Yii::$app->runAction('admin/user-auth/index', ['id' => 99999]);
    }

    public function testAUserHoldingAPermissionTheActorLacksIsForbidden(): void
    {
        $this->loginWithAuthUpdateOnly();
        $user = $this->getUserFromFixture('disabled');
        $this->assignPermission($user->id, User::AUTH_USER);

        $this->expectException(ForbiddenHttpException::class);
        Yii::$app->runAction('admin/user-auth/index', ['id' => $user->id]);
    }

    public function testTheOwnerIsForbidden(): void
    {
        $this->login();
        $owner = $this->getUserFromFixture('owner');

        $this->expectException(ForbiddenHttpException::class);
        Yii::$app->runAction('admin/user-auth/index', ['id' => $owner->id]);
    }

    public function testCreateAssignsThePermission(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');

        $response = $this->post('admin/user-auth/create', [
            'id' => $user->id,
            'name' => User::AUTH_USER,
            'type' => Item::TYPE_PERMISSION,
        ]);

        self::assertInstanceOf(Response::class, $response);
        self::assertArrayHasKey(User::AUTH_USER, Yii::$app->getAuthManager()->getPermissionsByUser($user->id));
        self::assertNotEmpty($this->getWebSession()->getFlash('success'));
    }

    /**
     * `Rbac\DbManager::assign()` hands back an existing assignment rather than failing, so a repeat writes no second
     * row or trail.
     */
    public function testAssigningTwiceIsIdempotent(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');
        $this->assignPermission($user->id, User::AUTH_USER_ASSIGN);

        $trails = Trail::find()->count();

        $this->post('admin/user-auth/create', [
            'id' => $user->id,
            'name' => User::AUTH_USER_ASSIGN,
            'type' => Item::TYPE_PERMISSION,
        ]);

        self::assertCount(1, Yii::$app->getAuthManager()->getPermissionsByUser($user->id));
        self::assertEquals($trails, Trail::find()->count());
    }

    /**
     * The button swaps the grid alone, which keeps the scroll position on a long list.
     */
    public function testAssigningSwapsOnlyTheGrid(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');
        $this->getWebRequest()->getHeaders()->set('HX-Request', 'true');

        $response = $this->post('admin/user-auth/create', [
            'id' => $user->id,
            'name' => User::AUTH_USER,
            'type' => Item::TYPE_PERMISSION,
        ]);

        self::assertInstanceOf(Response::class, $response);
        self::assertNull($response->getHeaders()->get('HX-Location'));

        $html = Yii::$app->runAction('admin/user-auth/index', ['id' => $user->id]);
        self::assertIsString($html);
        self::assertStringContainsString('hx-target="#auth-item-grid-view"', $html);
    }

    public function testCreateAssignsARole(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');

        $this->post('admin/user-auth/create', [
            'id' => $user->id,
            'name' => User::AUTH_ROLE_ADMIN,
            'type' => Item::TYPE_ROLE,
        ]);

        self::assertArrayHasKey(User::AUTH_ROLE_ADMIN, Yii::$app->getAuthManager()->getRolesByUser($user->id));
    }

    /**
     * `authUpdate` alone would otherwise be enough to hand the `admin` role to an account of one's own and take
     * the installation over.
     */
    public function testCreateRefusesAnItemTheActorDoesNotHold(): void
    {
        $this->loginWithAuthUpdateOnly();
        $user = $this->getUserFromFixture('disabled');

        try {
            $this->post('admin/user-auth/create', [
                'id' => $user->id,
                'name' => User::AUTH_ROLE_ADMIN,
                'type' => Item::TYPE_ROLE,
            ]);

            self::fail('The assignment was not refused.');
        } catch (ForbiddenHttpException) {
            self::assertEmpty(Yii::$app->getAuthManager()->getRolesByUser($user->id));
        }
    }

    public function testCreateAssignsAnItemTheActorHolds(): void
    {
        $this->loginWithAuthUpdateOnly();
        $user = $this->getUserFromFixture('disabled');

        $this->post('admin/user-auth/create', [
            'id' => $user->id,
            'name' => User::AUTH_USER_ASSIGN,
            'type' => Item::TYPE_PERMISSION,
        ]);

        self::assertArrayHasKey(
            User::AUTH_USER_ASSIGN,
            Yii::$app->getAuthManager()->getPermissionsByUser($user->id)
        );
    }

    public function testDeleteRevokesThePermission(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');
        $this->assignPermission($user->id, User::AUTH_USER_ASSIGN);

        $this->post('admin/user-auth/delete', [
            'id' => $user->id,
            'name' => User::AUTH_USER_ASSIGN,
            'type' => Item::TYPE_PERMISSION,
        ]);

        self::assertEmpty(Yii::$app->getAuthManager()->getPermissionsByUser($user->id));
        self::assertNotEmpty($this->getWebSession()->getFlash('success'));
    }

    public function testAnAdminAssignsAndRevokesTheManagerRole(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');
        $params = ['id' => $user->id, 'name' => User::AUTH_ROLE_MANAGER, 'type' => Item::TYPE_ROLE];

        $this->post('admin/user-auth/create', $params);
        self::assertArrayHasKey(User::AUTH_ROLE_MANAGER, Yii::$app->getAuthManager()->getRolesByUser($user->id));

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $html = Yii::$app->runAction('admin/user-auth/index', ['id' => $user->id]);

        self::assertIsString($html);
        self::assertStringContainsString(
            'user-auth/delete?id=' . $user->id . '&amp;name=' . User::AUTH_ROLE_MANAGER,
            $html
        );

        $this->post('admin/user-auth/delete', $params);
        self::assertEmpty(Yii::$app->getAuthManager()->getRolesByUser($user->id));
    }

    public function testDeleteRefusesARoleTheActorCannotPassOn(): void
    {
        $actor = $this->loginWithAuthUpdateOnly();

        $this->expectException(ForbiddenHttpException::class);

        $this->post('admin/user-auth/delete', [
            'id' => $actor->id,
            'name' => User::AUTH_ROLE_MANAGER,
            'type' => Item::TYPE_ROLE,
        ]);
    }

    public function testRevokingYourOwnPermissionLeadsToYourAccount(): void
    {
        $user = $this->loginWithAuthUpdateOnly();

        $response = $this->post('admin/user-auth/delete', [
            'id' => $user->id,
            'name' => User::AUTH_USER_ASSIGN,
            'type' => Item::TYPE_PERMISSION,
        ]);

        self::assertInstanceOf(Response::class, $response);
        self::assertStringEndsWith('/admin/account/update', (string)$response->getHeaders()->get('location'));
    }

    public function testDeleteReportsAnItemThatWasNotAssigned(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');

        $this->post('admin/user-auth/delete', [
            'id' => $user->id,
            'name' => User::AUTH_USER_ASSIGN,
            'type' => Item::TYPE_PERMISSION,
        ]);

        self::assertEmpty($this->getWebSession()->getFlash('success'));
        self::assertNotEmpty($this->getWebSession()->getFlash('danger'));
    }

    public function testAnUnknownItemIsNotFound(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');

        $this->expectException(NotFoundHttpException::class);

        $this->post('admin/user-auth/create', [
            'id' => $user->id,
            'name' => 'doesNotExist',
            'type' => Item::TYPE_PERMISSION,
        ]);
    }

    public function testAnItemOfTheWrongTypeIsNotFound(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');

        $this->expectException(NotFoundHttpException::class);

        // the permission exists, but is asked for as a role
        $this->post('admin/user-auth/create', [
            'id' => $user->id,
            'name' => User::AUTH_USER,
            'type' => Item::TYPE_ROLE,
        ]);
    }

    public function testAnUnknownTypeIsNotFound(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');

        $this->expectException(NotFoundHttpException::class);

        $this->post('admin/user-auth/create', [
            'id' => $user->id,
            'name' => User::AUTH_USER,
            'type' => 99,
        ]);
    }

    public function testCreateRefusesAGetRequest(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');

        $this->expectException(MethodNotAllowedHttpException::class);

        Yii::$app->runAction('admin/user-auth/create', [
            'id' => $user->id,
            'name' => User::AUTH_USER,
            'type' => Item::TYPE_PERMISSION,
        ]);
    }

    public function testDeleteRefusesAGetRequest(): void
    {
        $this->login();
        $user = $this->getUserFromFixture('disabled');

        $this->expectException(MethodNotAllowedHttpException::class);

        Yii::$app->runAction('admin/user-auth/delete', [
            'id' => $user->id,
            'name' => User::AUTH_USER,
            'type' => Item::TYPE_PERMISSION,
        ]);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function post(string $route, array $params): mixed
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $request = $this->getWebRequest();
        $request->setBodyParams([$request->csrfParam => $request->getCsrfToken()]);

        return Yii::$app->runAction($route, $params);
    }

    /**
     * An administrator holds every permission, so they may hand out any of them.
     */
    private function login(): User
    {
        $user = $this->getUserFromFixture('admin');
        $this->assignAdminRole($user->id);

        $this->getWebUser()->setIdentity($user);

        return $user;
    }

    /**
     * The actor holds `authUpdate` alone, so `Web\User::canManageUser()` answers for every target and only items they
     * hold may be handed out.
     */
    private function loginWithAuthUpdateOnly(): User
    {
        $user = $this->getUserFromFixture('admin');
        $this->assignPermission($user->id, User::AUTH_USER_ASSIGN);

        $this->getWebUser()->setIdentity($user);

        return $user;
    }
}
