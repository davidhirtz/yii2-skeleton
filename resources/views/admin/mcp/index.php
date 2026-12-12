<?php

declare(strict_types=1);

/**
 * @see \Hirtz\Skeleton\Modules\Admin\Controllers\McpController::actionIndex()
 *
 * @var View $this
 * @var Mcp $mcp
 * @var User $user
 */

use Hirtz\Skeleton\Helpers\Html;
use Hirtz\Skeleton\Html\A;
use Hirtz\Skeleton\Html\Div;
use Hirtz\Skeleton\Html\Pre;
use Hirtz\Skeleton\Mcp\Mcp;
use Hirtz\Skeleton\Models\User;
use Hirtz\Skeleton\Modules\Admin\Widgets\HintAlert;
use Hirtz\Skeleton\Modules\Admin\Widgets\Navs\AccountHeader;
use Hirtz\Skeleton\Modules\Admin\Widgets\Navs\AccountSubmenu;
use Hirtz\Skeleton\Web\View;
use Hirtz\Skeleton\Widgets\Buttons\Button;
use Hirtz\Skeleton\Widgets\Panels\InfoList;
use yii\helpers\Inflector;

$this->title(Yii::t('skeleton', 'MCP_CONNECT_TITLE'));

$url = $mcp->getResourceUrl();
$name = Inflector::slug(Yii::$app->name) ?: 'website';
$site = Html::encode(Yii::$app->name);
$isOAuth = $mcp->isOAuthEnabled();

$command = "claude mcp add --transport http $name $url";

if (!$isOAuth) {
    $command .= ' --header "Authorization: Bearer <token>"';
}

$header = Html::encode('"Authorization: Bearer <token>"');

$tokens = A::make()
    ->href(['/admin/mcp-token/index'])
    ->text(Yii::t('skeleton', 'MCP_TOKEN_PLURAL'))
    ->render();

$copy = fn (string $target): Button => Button::make()
    ->secondary()
    ->icon('clipboard')
    ->text(Yii::t('skeleton', 'CLIPBOARD_COPY_BUTTON'))
    ->attribute('data-copy', $target)
    ->attribute('data-copy-success', Yii::t('skeleton', 'CLIPBOARD_COPY_SUCCESS'));

echo AccountHeader::make()
    ->model($user);

echo AccountSubmenu::make();

echo HintAlert::make()
    ->content(Yii::t('skeleton', 'MCP_CONNECT_TEXT', [
        'site' => $site,
    ]));

echo InfoList::make()
    ->title($this->title)
    ->rows(function (InfoList $list) use ($command, $copy, $header, $isOAuth, $site, $tokens, $url): void {
        $list->addRow(
            Yii::t('skeleton', 'MCP_URL_LABEL'),
            Pre::make()->attribute('id', 'mcp-url')->text($url),
            $copy('#mcp-url'),
        );

        if ($isOAuth) {
            $list->addRow(
                'Claude',
                Div::make()->content(Yii::t('skeleton', 'MCP_CLAUDE_TEXT', [
                    'site' => $site,
                ])),
            );
        }

        $list->addRow(
            'Claude Code',
            Div::make()->content(
                Div::make()->content($isOAuth
                    ? Yii::t('skeleton', 'MCP_CLAUDE_CODE_TEXT')
                    : Yii::t('skeleton', 'MCP_CLAUDE_CODE_TOKEN_TEXT', [
                        'placeholder' => Html::encode('<token>'),
                        'tokens' => $tokens,
                    ])),
                Pre::make()->attribute('id', 'mcp-command')->text($command),
            ),
            $copy('#mcp-command'),
        );

        $list->addRow(
            Yii::t('skeleton', 'MCP_OTHER_LABEL'),
            // A div, since `.form-content` is a grid that would put a bare link on a line of its own
            Div::make()->content($isOAuth
                ? Yii::t('skeleton', 'MCP_OTHER_TEXT', [
                    'header' => $header,
                    'tokens' => $tokens,
                ])
                : Yii::t('skeleton', 'MCP_OTHER_TOKEN_TEXT', [
                    'header' => $header,
                    'tokens' => $tokens,
                ])),
        );
    });
