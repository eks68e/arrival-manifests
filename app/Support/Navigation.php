<?php

namespace App\Support;

use App\Approval\DisputeDesk;
use App\Approval\PilgrimClaims;
use App\Enums\ChangeKind;
use App\Enums\ListStage;
use App\Enums\Role;
use App\Models\ChangeRequest;
use App\Models\ManifestImport;
use App\Models\PasswordRequest;
use App\Models\User;

/** The side menu of each role. Hiding a link is only for comfort: every page checks the permission itself. */
class Navigation
{
    /** @return list<array{label: string, url: string, icon: string, active: bool, count: int, key: ?string, group: ?string}> */
    public static function for(User $user): array
    {
        $item = fn (string $label, string $route, string $icon, int $count = 0, ?string $key = null, ?bool $active = null) => [
            'label' => $label, 'url' => route($route), 'icon' => $icon, 'count' => $count, 'key' => $key,
            'active' => $active ?? request()->routeIs(explode('.', $route)[0].'.*', $route),
        ];

        $reports = [
            $item(__('Arrivals'), 'reports.arrivals', 'chart', active: request()->routeIs('reports.arrivals')),
            $item(__('Data quality'), 'reports.quality', 'shield', active: request()->routeIs('reports.quality')),
            $item(__('Audit log'), 'audit.index', 'search'),
        ];

        $work = match ($user->role) {
            Role::DataEntry, Role::Supervisor => [
                $item($user->hasRole(Role::DataEntry) ? __('Lists and upload') : __('Lists'), 'imports.index', 'list', self::listsWaitingFor($user), active: request()->routeIs('imports.*', 'records.*')),
                $item(__('Flights'), 'flights.index', 'plane'),
                $item(__('Pilgrims of two offices'), 'disputes.index', 'split', self::disputesWaitingFor($user)),
                $item(__('Change requests'), 'change-requests.index', 'swap', self::requestsWaitingFor($user)),
            ],
            Role::Reviewer => [
                $item(__('Lists'), 'imports.index', 'list', self::listsWaitingFor($user), active: request()->routeIs('imports.*', 'records.*')),
                $item(__('Flights'), 'flights.index', 'plane'),
                $item(__('Offices'), 'offices.index', 'home'),
                $item(__('Groups'), 'groups.index', 'people'),
                $item(__('Between offices'), 'disputes.index', 'split', app(DisputeDesk::class)->decidable()),
                $item(__('Change requests'), 'change-requests.index', 'swap', self::requestsWaitingFor($user)),
            ],
            Role::Administrator => [
                $item(__('Users'), 'users.index', 'people'),
                $item(__('Password requests'), 'password-requests.index', 'key', PasswordRequest::where('status', PasswordRequest::OPEN)->count()),
            ],
            default => [],
        };

        $in = fn (?string $group, array $items) => array_map(fn (array $item) => $item + ['group' => $group], $items);

        return [
            ...$in(null, [$item(__('Home'), 'dashboard', 'home')]),
            ...$in(__('Work'), $work),
            ...$in(__('Reports'), [...($user->hasRole(Role::Administrator) ? [] : $reports), $item(__('Decisions'), 'decisions.index', 'check')]),
            ...$in(__('Contact'), [
                $item(__('Messages'), 'messages.index', 'mail', $user->receivedMessages()->whereNull('read_at')->count(), 'messages'),
                $item(__('Notices'), 'notices.index', 'bell', $user->notices()->whereNull('read_at')->count(), 'notices'),
                $item(__('My account'), 'account.edit', 'user'),
            ]),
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

    /** Change requests whose next answer is from this person. */
    public static function requestsWaitingFor(User $user): int
    {
        $status = match ($user->role) {
            Role::Supervisor => ChangeRequest::WITH_SUPERVISOR,
            Role::Reviewer => ChangeRequest::OPEN,
            default => null,
        };

        return $status ? ChangeRequest::visibleTo($user)->where('status', $status)->when($user->hasRole(Role::Reviewer), fn ($query) => $query->where('kind', '!=', ChangeKind::Claim))->count() : 0;
    }

    /** Pilgrims whom another office also lists, and for whom data entry has not sent a request yet. */
    public static function disputesWaitingFor(User $user): int
    {
        if (! $user->hasRole(Role::DataEntry)) {
            return 0;
        }

        $passports = app(DisputeDesk::class)->ofOffice($user->office_id)->pluck('passport_no')->unique();
        $asked = app(PilgrimClaims::class)->about($passports)->where('office_id', $user->office_id)->whereIn('status', ChangeRequest::UNANSWERED);

        return $passports->diff($asked->pluck('changes.passport_no'))->count();
    }
}
