<?php

namespace App\Filament\Panel\Resources\AccessProfiles\Pages;

use App\Filament\Panel\Resources\AccessProfiles\AccessProfileResource;
use App\Filament\Panel\Resources\AccessProfiles\RelationManagers\RolesRelationManager;
use App\Filament\Panel\Resources\AccessProfiles\RelationManagers\UsersRelationManager;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Guava\FilamentModalRelationManagers\Actions\RelationManagerAction;
use Filament\Resources\Pages\EditRecord;

class EditAccessProfile extends EditRecord
{
    protected static string $resource = AccessProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label('Delete Role Bundle')
                ->icon('heroicon-m-trash')
                ->color('danger'),
            ActionGroup::make([
                RelationManagerAction::make()
                    ->label('Manage Roles')
                    ->record($this->getRecord())
                    ->slideOver()
                    ->icon('heroicon-m-shield-check')
                    ->relationManager(RolesRelationManager::make()),
                RelationManagerAction::make()
                    ->label('Manage Users')
                    ->slideOver()
                    ->icon('heroicon-m-users')
                    ->record($this->getRecord())
                    ->relationManager(UsersRelationManager::make()),
            ])
                ->button()
                ->label('Manage Relations')
                ->color('primary')
                ->icon('heroicon-m-cog'),
        ];
    }

    /**
     * Temp holder for role ids from the form.
     */
    protected array $tempRoleIds = [];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // Populate the app_roles form state from the database
        $assignedRoles = $this->record->roles->pluck('id', 'application_id')->toArray();

        $appRoles = [];
        $apps = \App\Domain\Iam\Models\Application::with('roles')->get();
        foreach ($apps as $app) {
            if ($app->roles->isEmpty()) {
                continue;
            }
            $appRoles[$app->id] = $assignedRoles[$app->id] ?? 'none';
        }

        $data['app_roles'] = $appRoles;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $roleIds = $data['app_roles'] ?? [];

        // app_roles is keyed by application_id → role_id; flatten to plain list.
        $this->tempRoleIds = array_values(array_unique(array_filter(
            is_array($roleIds) ? array_values($roleIds) : [],
            fn ($id) => is_numeric($id) && (int) $id > 0
        )));

        unset($data['roles'], $data['role_ids'], $data['app_roles']);

        return $data;
    }

    protected function afterSave(): void
    {
        $this->record->roles()->sync($this->tempRoleIds);

        // Clear cache for all users who have this access profile
        // so their roles_by_app is refreshed immediately.
        foreach ($this->record->users as $user) {
            $user->clearRelationshipCaches();
        }
    }
}
