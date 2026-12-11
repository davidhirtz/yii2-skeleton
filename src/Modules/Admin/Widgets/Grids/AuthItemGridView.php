<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Modules\Admin\Widgets\Grids;

use Hirtz\Skeleton\Html\Mark;
use Hirtz\Skeleton\Html\A;
use Hirtz\Skeleton\Html\Div;
use Hirtz\Skeleton\Html\Span;
use Hirtz\Skeleton\Html\Ul;
use Hirtz\Skeleton\Models\AuthItem;
use Hirtz\Skeleton\Models\User;
use Hirtz\Skeleton\Modules\Admin\Controllers\UserAuthController;
use Hirtz\Skeleton\Widgets\Buttons\Button;
use Hirtz\Skeleton\Widgets\Grids\Columns\ButtonColumn;
use Hirtz\Skeleton\Widgets\Grids\Columns\Column;
use Hirtz\Skeleton\Widgets\Grids\Columns\DataColumn;
use Hirtz\Skeleton\Widgets\Grids\GridView;
use Hirtz\Skeleton\Widgets\Icon;
use Hirtz\Skeleton\Widgets\Traits\UserWidgetTrait;
use Override;
use Stringable;
use Yii;

/**
 * @extends GridView<AuthItem>
 */
class AuthItemGridView extends GridView
{
    use UserWidgetTrait;

    #[Override]
    public function configure(): void
    {
        // Literal: an assign swaps the grid after a redirect, a second request counting ids anew.
        $this->attributes['id'] ??= 'auth-item-grid-view';

        if ($this->user) {
            $this->rowAttributes = fn (AuthItem $authItem) => ($authItem->isAssigned || $authItem->isInherited)
                ? ['class' => 'is-selected']
                : null;
        }

        $this->columns ??= [
            $this->getTypeColumn(),
            $this->getNameColumn(),
            $this->getDescriptionColumn(),
            $this->user ? $this->getButtonColumn() : $this->getUsersColumn(),
        ];

        parent::configure();
    }

    protected function getTypeColumn(): Column
    {
        return Column::make()
            ->content($this->getTypeColumnContent(...))
            ->hiddenForSmallDevices()
            ->centered();
    }

    protected function getTypeColumnContent(AuthItem $authItem): Stringable
    {
        return Icon::make()->name($authItem->getTypeIcon())
            ->tooltip($authItem->getTypeName());
    }

    protected function getNameColumn(): DataColumn
    {
        return DataColumn::make()
            ->property('name')
            ->content($this->getNameColumnContent(...));
    }

    protected function getNameColumnContent(AuthItem $authItem): Stringable
    {
        return Div::make()
            ->class($authItem->isRole() ? 'strong' : null)
            ->content($authItem->getLabel());
    }

    protected function getDescriptionColumn(): Column
    {
        return Column::make()
            ->title(Yii::t('skeleton', 'AUTH_ITEM_INHERITED_LABEL'))
            ->content($this->getDescriptionColumnContent(...))
            ->hiddenForSmallDevices();
    }

    protected function getDescriptionColumnContent(AuthItem $authItem): Stringable
    {
        $items = [];

        foreach ($authItem->children as $child) {
            $label = $child->getLabel();
            $isActive = $this->user && !$authItem->isAssigned && ($child->isAssigned || $child->isInherited);

            $items[] = $isActive ? Mark::make()->content($label)->render() : $label;
        }

        return Ul::make()->items(...array_filter($items));
    }

    protected function getUsersColumn(): Column
    {
        return Column::make()
            ->title(Yii::t('skeleton', 'USER_PLURAL'))
            ->content($this->getUsersColumnColumn(...));
    }

    /**
     * @see UserAuthController::actionIndex()
     */
    protected function getUsersColumnColumn(AuthItem $authItem): Stringable
    {
        $items = array_map(
            fn (User $user) => $this->webuser->can(User::AUTH_USER_ASSIGN, ['user' => $user])
                ? A::make()
                    ->text($user->getUsername())
                    ->href(['/admin/user-auth/index', 'id' => $user->id])
                : Span::make()
                    ->text($user->getUsername()),
            $authItem->users
        );

        return Ul::make()
            ->class('list-unstyled')
            ->items(...$items);
    }

    protected function getButtonColumn(): ?Column
    {
        return ButtonColumn::make()
            ->content($this->getButtonColumnContent(...));
    }

    /**
     * An item the acting user cannot pass on offers no button: {@see UserAuthController::getAuthItem()}
     * refuses it either way.
     *
     * @see UserAuthController::actionCreate()
     * @see UserAuthController::actionDelete()
     */
    protected function getButtonColumnContent(AuthItem $authItem): string
    {
        if (!$this->webuser->canAssignAuthItem($authItem->name)) {
            return '';
        }

        $route = [
            $authItem->isAssigned ? '/admin/user-auth/delete' : '/admin/user-auth/create',
            'id' => $this->user->id,
            'name' => $authItem->name,
            'type' => $authItem->type,
        ];

        $tooltip = $authItem->isAssigned
            ? Yii::t('skeleton', 'AUTH_ITEM_REVOKE_BUTTON', ['auth' => $authItem->getTypeName()])
            : Yii::t('skeleton', 'AUTH_ITEM_ASSIGN_BUTTON', ['auth' => $authItem->getTypeName()]);

        return Button::make()
            ->primary()
            ->icon($authItem->isAssigned ? 'ban' : 'star')
            ->tooltip($tooltip)
            ->replace($route, '#' . $this->getId())
            ->render();
    }
}
