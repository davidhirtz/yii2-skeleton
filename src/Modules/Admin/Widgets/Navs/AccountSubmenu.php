<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Modules\Admin\Widgets\Navs;

use Hirtz\Skeleton\Credentials\Credentials;
use Hirtz\Skeleton\Mcp\Mcp;
use Hirtz\Skeleton\Modules\Admin\Controllers\CredentialController;
use Hirtz\Skeleton\Modules\Admin\Controllers\AccountController;
use Hirtz\Skeleton\Modules\Admin\Controllers\GrantController;
use Hirtz\Skeleton\Modules\Admin\Controllers\McpController;
use Hirtz\Skeleton\Modules\Admin\Controllers\McpTokenController;
use Hirtz\Skeleton\Widgets\Navs\NavItem;
use Hirtz\Skeleton\Widgets\Navs\Submenu;
use Override;
use Yii;

class AccountSubmenu extends Submenu
{
    #[Override]
    protected function configure(): void
    {
        $this->addItem(
            settings: $this->getSettingsItem(),
            logins: $this->getLoginItem(),
            security: $this->getSecurityItem(),
            mcp: $this->getMcpItem(),
            grants: $this->getGrantItem(),
            tokens: $this->getMcpTokenItem(),
            credentials: $this->getCredentialItem(),
        );

        parent::configure();
    }

    /**
     * @see AccountController::actionUpdate()
     */
    protected function getSettingsItem(): NavItem
    {
        return NavItem::make()
            ->label(Yii::t('skeleton', 'ACCOUNT_SETTINGS_LABEL'))
            ->url(['/admin/account/update'])
            ->icon('user');
    }

    /**
     * @see AccountController::actionCredentials()
     */
    protected function getLoginItem(): NavItem
    {
        return NavItem::make()
            ->label(Yii::t('skeleton', 'USER_LOGIN_TYPE_LOGIN_NAME'))
            ->url(['/admin/account/credentials'])
            ->icon('key');
    }

    /**
     * @see AccountController::actionSecurity()
     */
    protected function getSecurityItem(): ?NavItem
    {
        return $this->webuser->enableTwoFactorAuthentication
            ? NavItem::make()
                ->label(Yii::t('skeleton', 'ACCOUNT_SECURITY_LABEL'))
                ->url(['/admin/account/security'])
                ->icon('shield-halved')
            : null;
    }

    /**
     * @see CredentialController::actionIndex()
     */
    protected function getCredentialItem(): ?NavItem
    {
        return Credentials::getComponent()->getProviders()
            ? NavItem::make()
                ->label(Yii::t('skeleton', 'CREDENTIAL_PLURAL'))
                ->url(['/admin/credential/index'])
                ->routes(['admin/credential/'])
                ->icon('lock')
            : null;
    }

    /**
     * @see McpController::actionIndex()
     */
    protected function getMcpItem(): ?NavItem
    {
        return Mcp::getComponent()->enableHttp
            ? NavItem::make()
                ->label(Yii::t('skeleton', 'MCP_CONNECT_LABEL'))
                ->url(['/admin/mcp/index'])
                ->icon('robot')
            : null;
    }

    /**
     * @see McpTokenController::actionIndex()
     */
    protected function getMcpTokenItem(): ?NavItem
    {
        return Mcp::getComponent()->enableHttp
            ? NavItem::make()
                ->label(Yii::t('skeleton', 'MCP_TOKEN_PLURAL'))
                ->url(['/admin/mcp-token/index'])
                ->routes(['admin/mcp-token/'])
                ->icon('key')
            : null;
    }

    /**
     * @see GrantController::actionIndex()
     */
    protected function getGrantItem(): ?NavItem
    {
        return Mcp::getComponent()->isOAuthEnabled()
            ? NavItem::make()
                ->label(Yii::t('skeleton', 'GRANT_PLURAL'))
                ->url(['/admin/grant/index'])
                ->icon('plug')
            : null;
    }
}
