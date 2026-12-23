<?php

namespace App\Support;

use App\Approval\DisputeDesk;
use App\Enums\ListStage;
use App\Enums\Role;
use App\Models\ChangeRequest;
use App\Models\ManifestImport;
use App\Models\User;

/** The side menu of each role. Hiding a link is only for comfort: every page checks the permission itself. */
class Navigation
{
    /** @return list<array{label: string, url: string, icon: string, active: bool, count: int, key: ?string}> */
    public static function for(User $user): array
    {
        $item = fn (string $label, string $route, string $icon, int $count = 0, ?string $key = null, ?bool $active = null) => [
            'label' => $label, 'url' => route($route), 'icon' => $icon, 'count' => $count, 'key' => $key,
            'active' => $active ?? request()->routeIs(explode('.', $route)[0].'.*', $route),
        ];

        $work = match ($user->role) {
            Role::DataEntry, Role::Supervisor => [
                $item($user->hasRole(Role::DataEntry) ? __('Lists and upload') : __('Lists'), 'imports.index', 'list', self::listsWaitingFor($user), active: request()->routeIs('imports.*', 'records.*')),
                $item(__('Flights'), 'flights.index', 'plane'),
                $item(__('Change requests'), 'change-requests.index', 'swap', self::requestsWaitingFor($user)),
                $item(__('Audit log'), 'audit.index', 'search'),
            ],
            Role::Reviewer => [
                $item(__('Lists'), 'imports.index', 'list', self::listsWaitingFor($user), active: request()->routeIs('imports.*', 'records.*')),
                $item(__('Flights'), 'flights.index', 'plane'),
                $item(__('Between offices'), 'disputes.index', 'split', app(DisputeDesk::class)->open()->count()),
                $item(__('Change requests'), 'change-requests.index', 'swap', self::requestsWaitingFor($user)),
                $item(__('Audit log'), 'audit.index', 'search'),
            ],
            Role::Administrator => [$item(__('Users'), 'users.index', 'people')],
            default => [],
        };

        return [
            $item(__('Dashboard'), 'dashboard', 'home'),
            ...$work,
            $item(__('Decisions'), 'decisions.index', 'check'),
            $item(__('Messages'), 'messages.index', 'mail', $user->receivedMessages()->whereNull('read_at')->count(), 'messages'),
            $item(__('Notices'), 'notices.index', 'bell', $user->notices()->whereNull('read_at')->count(), 'notices'),
            $item(__('My account'), 'account.edit', 'user'),
        ];
    }

    /** Lists whose next step is this person's. */
    public static function listsWaitingFor(User $user): int
    {
        $stages = match ($user->role) {
            Role::DataEntry => [ListStage::Returned],
            Role::Supervisor => [ListStage::SupervisorReview, ListStage::ReturnedToSupervisor],
            Role::Reviewer => [ListStage::OperationsReview],
            default => [],
        };

        return ManifestImport::visibleTo($user)->where('is_current', true)->whereIn('stage', $stages)->count();
    }

    public static function requestsWaitingFor(User $user): int
    {
        $status = match ($user->role) {
            Role::Supervisor => ChangeRequest::WITH_SUPERVISOR,
            Role::Reviewer => ChangeRequest::OPEN,
            default => null,
        };

        return $status ? ChangeRequest::visibleTo($user)->where('status', $status)->count() : 0;
    }
}
