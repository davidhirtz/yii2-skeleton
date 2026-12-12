<?php

declare(strict_types=1);

/**
 * @see \Hirtz\Skeleton\Modules\Admin\Controllers\GrantController::actionIndex()
 *
 * @var View $this
 * @var ActiveDataProvider $grants
 * @var Mcp $mcp
 * @var User $user
 */

use Hirtz\Skeleton\Helpers\Html;
use Hirtz\Skeleton\Html\A;
use Hirtz\Skeleton\Html\Div;
use Hirtz\Skeleton\Html\TextInput;
use Hirtz\Skeleton\Mcp\Mcp;
use Hirtz\Skeleton\Models\User;
use Hirtz\Skeleton\Modules\Admin\Widgets\Grids\GrantGridView;
use Hirtz\Skeleton\Modules\Admin\Widgets\HintAlert;
use Hirtz\Skeleton\Modules\Admin\Widgets\Navs\AccountHeader;
use Hirtz\Skeleton\Modules\Admin\Widgets\Navs\AccountSubmenu;
use Hirtz\Skeleton\Web\View;
use Hirtz\Skeleton\Widgets\Buttons\Button;
use Hirtz\Skeleton\Widgets\Forms\InputGroup;
use Hirtz\Skeleton\Widgets\Grids\GridContainer;
use Hirtz\Skeleton\Widgets\Panels\InfoList;
use yii\data\ActiveDataProvider;

$this->title(Yii::t('skeleton', 'GRANT_NAV_LABEL'));

$site = Html::encode(Yii::$app->name);

echo AccountHeader::make()
    ->model($user);

echo AccountSubmenu::make();

echo HintAlert::make()
    ->content(Yii::t('skeleton', 'MCP_CONNECT_TEXT', [
        'site' => $site,
    ]));

if ($grants->getCount()) {
    echo GridContainer::make()
        ->grid(GrantGridView::make()
            ->provider($grants));
}

echo InfoList::make()
    ->rows(function (InfoList $list) use ($mcp, $site): void {
        $copy = Yii::t('skeleton', 'CLIPBOARD_COPY_BUTTON');

        $list->addRow(
            Yii::t('skeleton', 'MCP_URL_LABEL'),
            InputGroup::make()
                ->content(TextInput::make()
                    ->attribute('id', 'mcp-url')
                    ->attribute('aria-label', Yii::t('skeleton', 'MCP_URL_LABEL'))
                    ->value($mcp->getResourceUrl())
                    ->readonly())
                ->append(Button::make()
                    ->class('btn')
                    ->icon('clipboard')
                    ->tooltip($copy)
                    ->attribute('aria-label', $copy)
                    ->attribute('data-copy', '#mcp-url')
                    ->attribute('data-copy-success', Yii::t('skeleton', 'CLIPBOARD_COPY_SUCCESS'))),
        );

        // Each text in a div, since `.form-content` is a grid that would put a bare link on a line of its own
        $list->addRow(
            'Claude',
            Div::make()->content(Yii::t('skeleton', 'MCP_CLAUDE_TEXT', [
                'site' => $site,
            ])),
        );

        $list->addRow(
            'ChatGPT',
            Div::make()->content(Yii::t('skeleton', 'MCP_CHATGPT_TEXT', [
                'site' => $site,
            ])),
        );

        $list->addRow(
            Yii::t('skeleton', 'MCP_OTHER_LABEL'),
            Div::make()->content(Yii::t('skeleton', 'MCP_OTHER_TEXT', [
                'header' => Html::encode('"Authorization: Bearer <token>"'),
                'tokens' => A::make()
                    ->href(['/admin/mcp-token/index'])
                    ->text(Yii::t('skeleton', 'MCP_TOKEN_PLURAL'))
                    ->render(),
            ])),
        );
    });
