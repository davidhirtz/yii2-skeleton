<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Tests\Web;

use Hirtz\Skeleton\Models\User;
use Hirtz\Skeleton\Test\TestCase;
use Hirtz\Skeleton\Test\Traits\UserFixtureTrait;
use Yii;

class UserCanTest extends TestCase
{
    use UserFixtureTrait;

    public function testTheOwnerCannotBeManagedByAnotherUser(): void
    {
        $owner = $this->getUserFromFixture('owner');
        $admin = $this->getUserFromFixture('admin');

        $this->assignAdminRole($admin->id);
        $this->loginAs($admin);

        self::assertFalse($this->getWebUser()->can(User::AUTH_USER, ['user' => $owner]));
        self::assertFalse($this->getWebUser()->can(User::AUTH_USER_ASSIGN, ['user' => $owner]));
    }

    public function testAnAdminCanManageAnOrdinaryUser(): void
    {
        $admin = $this->getUserFromFixture('admin');
        $other = $this->getUserFromFixture('disabled');

        $this->assignAdminRole($admin->id);
        $this->loginAs($admin);

        self::assertTrue($this->getWebUser()->can(User::AUTH_USER, ['user' => $other]));
    }

    public function testAUserCannotManageSomeoneWithMorePermissions(): void
    {
        $editor = $this->getUserFromFixture('disabled');
        $admin = $this->getUserFromFixture('admin');

        // The editor may manage users, but holds nothing else the admin holds
        $this->assignPermission($editor->id, User::AUTH_USER);
        $this->assignAdminRole($admin->id);

        $this->loginAs($editor);

        self::assertTrue($this->getWebUser()->can(User::AUTH_USER, ['user' => $editor]));
        self::assertFalse($this->getWebUser()->can(User::AUTH_USER, ['user' => $admin]));
    }

    public function testAnActorHoldingEverythingIsAnsweredWithoutALookup(): void
    {
        $admin = $this->getUserFromFixture('admin');
        $other = $this->getUserFromFixture('disabled');

        $this->assignAdminRole($admin->id);
        $this->loginAs($admin);

        $webuser = $this->getWebUser();
        $count = count(Yii::$app->getAuthManager()->getPermissions());

        self::assertCount($count, Yii::$app->getAuthManager()->getPermissionsByUser($admin->id));
        self::assertTrue($webuser->canManageUser($other));
    }

    public function testThePermissionIsStillCheckedForAManageableUser(): void
    {
        $editor = $this->getUserFromFixture('disabled');
        $other = $this->getUserFromFixture('admin');

        $this->loginAs($editor);

        self::assertTrue($this->getWebUser()->canManageUser($other));
        self::assertFalse($this->getWebUser()->can(User::AUTH_USER, ['user' => $other]));
    }

    public function testTheManagerRolesPermissionsDoNotManageAManager(): void
    {
        $actor = $this->getUserFromFixture('disabled');
        $manager = $this->getUserFromFixture('admin');

        $auth = Yii::$app->getAuthManager();

        foreach ($auth->getPermissionsByRole(User::AUTH_ROLE_MANAGER) as $permission) {
            $auth->assign($permission, $actor->id);
        }

        $this->assignManagerRole($manager->id);
        $this->loginAs($actor);

        self::assertFalse($this->getWebUser()->can(User::AUTH_ROLE_MANAGER));
        self::assertFalse($this->getWebUser()->canManageUser($manager));
    }

    public function testAnAdminCanManageAManager(): void
    {
        $admin = $this->getUserFromFixture('owner');
        $manager = $this->getUserFromFixture('admin');

        $admin->updateAttributes(['is_owner' => false]);
        $this->assignAdminRole($admin->id);
        $this->assignManagerRole($manager->id);
        $this->loginAs($admin);

        self::assertTrue($this->getWebUser()->canManageUser($manager));
    }

    public function testAnAdminCanAssignTheOtherRoles(): void
    {
        $admin = $this->getUserFromFixture('admin');
        $this->assignAdminRole($admin->id);
        $this->loginAs($admin);

        self::assertFalse($this->getWebUser()->can(User::AUTH_ROLE_MANAGER));
        self::assertTrue($this->getWebUser()->canAssignAuthItem(User::AUTH_ROLE_MANAGER));
        self::assertTrue($this->getWebUser()->canAssignAuthItem(User::AUTH_ROLE_ADMIN));
        self::assertFalse($this->getWebUser()->canAssignAuthItem('doesNotExist'));
    }

    public function testAnAdminCannotAssignARoleWithAPermissionTheyLack(): void
    {
        $auth = Yii::$app->getAuthManager();

        $permission = $auth->createPermission('testPermission');
        $auth->add($permission);

        $role = $auth->createRole('testRole');
        $auth->add($role);
        $auth->addChild($role, $permission);

        $admin = $this->getUserFromFixture('admin');
        $this->assignAdminRole($admin->id);
        $this->loginAs($admin);

        self::assertFalse($this->getWebUser()->canAssignAuthItem('testRole'));
        self::assertFalse($this->getWebUser()->canAssignAuthItem('testPermission'));
    }

    public function testAManagerCanAssignTheirOwnRoleButNotAdmin(): void
    {
        $manager = $this->getUserFromFixture('admin');
        $this->assignManagerRole($manager->id);
        $this->loginAs($manager);

        self::assertTrue($this->getWebUser()->canAssignAuthItem(User::AUTH_ROLE_MANAGER));
        self::assertFalse($this->getWebUser()->canAssignAuthItem(User::AUTH_ROLE_ADMIN));
    }

    public function testHoldingARolesPermissionsDoesNotAssignTheRole(): void
    {
        $actor = $this->getUserFromFixture('disabled');
        $auth = Yii::$app->getAuthManager();

        foreach ($auth->getPermissionsByRole(User::AUTH_ROLE_MANAGER) as $permission) {
            $auth->assign($permission, $actor->id);
        }

        $this->loginAs($actor);

        self::assertFalse($this->getWebUser()->canAssignAuthItem(User::AUTH_ROLE_MANAGER));
    }

    private function loginAs(User $user): void
    {
        $this->getWebUser()->disableRbacForOwner = false;
        $this->getWebUser()->setIdentity($user);
    }
}
