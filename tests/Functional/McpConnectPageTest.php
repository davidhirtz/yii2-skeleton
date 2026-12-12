<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Tests\Functional;

use Hirtz\Skeleton\Models\Forms\LoginForm;
use Hirtz\Skeleton\Models\OAuthGrant;
use Hirtz\Skeleton\Test\TestCase;
use Hirtz\Skeleton\Test\Traits\FunctionalTestTrait;
use Hirtz\Skeleton\Test\Traits\UserFixtureTrait;
use Override;

class McpConnectPageTest extends TestCase
{
    use FunctionalTestTrait;
    use UserFixtureTrait;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->config['components']['mcp'] = ['enableHttp' => true, 'enableOAuth' => true];
        $this->reloadApplication();
    }

    public function testThePageExplainsHowToConnectBeforeAnyAppIs(): void
    {
        $this->login();
        $this->open('admin/grant/index');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.tabs a.active[href="/admin/grant/index"]');
        self::assertSelectorExists('a.nav-link.active[href="/admin/account/update"]');
        self::assertSelectorNotExists('.grid');
        self::assertSelectorNotExists('.card-header');
        self::assertSelectorExists('.input-group input#mcp-url[readonly][value="https://www.test.localhost/mcp"]');
        self::assertSelectorExists('.input-group-append button[data-copy="#mcp-url"][data-tooltip][aria-label="Copy"]');
        self::assertAnySelectorTextContains('.form-row', 'Add custom connector');
        self::assertAnySelectorTextContains('.form-row', 'Add custom MCP server');
        self::assertSelectorExists('.card a[href="/admin/mcp-token/index"]');
    }

    public function testAConnectedAppIsListedAboveTheInstructions(): void
    {
        $grant = OAuthGrant::create();
        $grant->user_id = $this->getUserFromFixture('owner')->id;
        $grant->client_id = 'https://claude.ai/oauth/mcp-oauth-client-metadata';
        $grant->client_name = 'Claude';
        $grant->resource = 'https://www.test.localhost/mcp';
        $grant->scope = OAuthGrant::SCOPE_WRITE;
        $grant->insert();

        $this->login();
        $this->open('admin/grant/index');

        self::assertSelectorTextContains('.grid', 'Claude');
        self::assertSelectorExists('#mcp-url');
    }

    public function testATokenNamesTheAddressItIsSentTo(): void
    {
        $this->config['components']['mcp'] = ['enableHttp' => true];
        $this->reloadApplication();

        $this->login();
        $this->open('admin/grant/index');
        self::assertResponseStatusCodeSame(404);

        $this->open('admin/mcp-token/create');
        $this->submit(values: $this->prefixFormValues('McpTokenForm', ['expires' => '30']));

        self::assertAnySelectorTextContains('.alert', 'sent to https://www.test.localhost/mcp');
    }

    private function login(): void
    {
        $this->open('admin/account/login');

        $this->submit(values: $this->prefixFormValues(LoginForm::instance()->formName(), [
            'email' => $this->getUserFromFixture('owner')->email,
            'password' => 'password',
        ]));
    }
}
