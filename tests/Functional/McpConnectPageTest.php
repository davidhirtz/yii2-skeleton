<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Tests\Functional;

use Hirtz\Skeleton\Models\Forms\LoginForm;
use Hirtz\Skeleton\Test\TestCase;
use Hirtz\Skeleton\Test\Traits\FunctionalTestTrait;
use Hirtz\Skeleton\Test\Traits\UserFixtureTrait;
use Yii;
use yii\helpers\Inflector;

class McpConnectPageTest extends TestCase
{
    use FunctionalTestTrait;
    use UserFixtureTrait;

    public function testThePageIsMissingWithoutTheEndpoint(): void
    {
        $this->login();
        $this->open('admin/mcp/index');

        self::assertResponseStatusCodeSame(404);

        $this->open('admin/account/update');
        self::assertSelectorNotExists('.tabs a[href="/admin/mcp/index"]');
    }

    public function testATokenConnectsWithoutOAuth(): void
    {
        $this->enableMcp(['enableHttp' => true]);

        $this->login();
        $this->open('admin/mcp/index');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.tabs a.active[href="/admin/mcp/index"]');
        self::assertSelectorNotExists('.tabs a.active[href="/admin/mcp-token/index"]');
        self::assertSelectorExists('a.nav-link.active[href="/admin/account/update"]');
        self::assertSelectorTextSame('#mcp-url', 'https://www.test.localhost/mcp');
        self::assertSelectorExists('button[data-copy="#mcp-url"]');
        self::assertSelectorTextSame('#mcp-command', 'claude mcp add --transport http ' . $this->getServerName()
            . ' https://www.test.localhost/mcp --header "Authorization: Bearer <token>"');
        self::assertAnySelectorTextNotContains('.form-row', 'Add custom connector');
        self::assertSelectorExists('.card a[href="/admin/mcp-token/index"]');
    }

    public function testClaudeConnectsThroughOAuth(): void
    {
        $this->enableMcp(['enableHttp' => true, 'enableOAuth' => true]);

        $this->login();
        $this->open('admin/mcp/index');

        self::assertResponseIsSuccessful();
        self::assertAnySelectorTextContains('.form-row', 'Add custom connector');
        self::assertSelectorTextSame('#mcp-command', 'claude mcp add --transport http ' . $this->getServerName()
            . ' https://www.test.localhost/mcp');
    }

    public function testAGuestIsSentToTheLogin(): void
    {
        $this->enableMcp(['enableHttp' => true]);

        $this->open('admin/mcp/index');

        self::assertCurrentUrlEquals('https://www.test.localhost/admin/account/login?returnUrl='
            . urlencode('https://www.test.localhost/admin/mcp/index'));
    }

    private function login(): void
    {
        $this->open('admin/account/login');

        $this->submit(values: $this->prefixFormValues(LoginForm::instance()->formName(), [
            'email' => $this->getUserFromFixture('owner')->email,
            'password' => 'password',
        ]));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function enableMcp(array $config): void
    {
        $this->config['components']['mcp'] = $config;
        $this->reloadApplication();
    }

    private function getServerName(): string
    {
        return Inflector::slug(Yii::$app->name);
    }
}
