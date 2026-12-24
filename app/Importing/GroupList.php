<?php

namespace App\Importing;

use App\Approval\DecisionLog;
use App\Approval\Notifier;
use App\Enums\DecisionAction;
use App\Models\Group;
use App\Models\Office;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Adds groups of the operations team, from the form or from a file like groups.csv. */
class GroupList
{
    public const COLUMNS = ['group_code', 'office_code', 'capacity', 'flight_no', 'arrival_makkah_time', 'airport'];

    public const MOST_PLACES = 1000;

    public function __construct(private readonly DecisionLog $log, private readonly Notifier $notify) {}

    /**
     * @return array<string, array<string, ?string>> by the line they came from
     *
     * @throws ImportFailed
     */
    public function read(string $contents): array
    {
        $titles = null;
        $rows = [];

        foreach (Text::lines($contents) as $index => $line) {
            if (trim($line, " ,;\t") === '') {
                continue;
            }

            $cells = array_map(Text::tidy(...), str_getcsv($line, ',', '"', ''));

            if ($titles === null) {
                $titles = array_map(strtolower(...), $cells);
                if ($missing = array_diff(self::COLUMNS, $titles)) {
                    throw new ImportFailed(__('These columns are missing: :columns', ['columns' => implode(', ', $missing)]));
                }
            } elseif (count($cells) !== count($titles)) {
                throw new ImportFailed(__('Line :line: :problem', ['line' => $index + 1, 'problem' => __('The number of columns does not match the header.')]));
            } else {
                $rows[__('Line :line', ['line' => $index + 1])] = array_combine($titles, $cells);
            }
        }

        return $rows ?: throw new ImportFailed(__('There are no groups in this file.'));
    }

    /**
     * All or nothing. A group that is already there with the same values is left alone. One with other values is
     * refused: people may already be approved in it, so a change needs more than a new file.
     *
     * @param  array<string, array<string, ?string>>  $rows  by the line they came from
     * @return int how many were added
     *
     * @throws ImportFailed
     */
    public function add(array $rows, User $by, ?string $filename = null): int
    {
        return DB::transaction(function () use ($rows, $by, $filename) {
            $offices = Office::all()->keyBy('code');
            $added = [];

            foreach ($rows as $where => $row) {
                $values = $this->values($where, $row, $offices->all());
                $group = Group::firstWhere('code', $values['code']);

                if (! $group) {
                    Group::create($values);
                    $added[$values['office_id']][] = $values['code'];
                } elseif (array_diff_assoc(array_map(strval(...), $values), array_map(strval(...), $group->only(array_keys($values))))) {
                    throw new ImportFailed("{$where}: ".__('Group :group already exists with other values. Existing groups cannot be changed here.', ['group' => $values['code']]));
                }
            }

            foreach ($added as $officeId => $codes) {
                $details = [...($filename ? [['field' => 'file', 'old' => null, 'new' => $filename]] : []), ...array_map(fn ($code) => ['field' => 'group', 'old' => null, 'new' => $code], $codes)];
                $this->log->record(DecisionAction::GroupsAdded, $by, details: $details, officeId: $officeId);
                $this->notify->tell($this->notify->office($officeId), 'Operations added groups for your center: :groups.', ['groups' => implode(', ', $codes)], route('flights.index', absolute: false));
            }

            return array_sum(array_map(count(...), $added));
        });
    }

    /**
     * @param  array<string, ?string>  $row
     * @param  array<string, Office>  $offices
     * @return array<string, mixed>
     */
    private function values(string $where, array $row, array $offices): array
    {
        $row = ['group_code' => mb_strtoupper((string) $row['group_code']), 'flight_no' => mb_strtoupper(preg_replace('/\s+/', '', (string) $row['flight_no'])), 'airport' => mb_strtoupper((string) $row['airport'])] + $row;
        $check = Validator::make($row, [
            'group_code' => ['required', 'regex:/^[A-Z0-9][A-Z0-9-]{1,19}$/'],
            'capacity' => ['required', 'integer', 'between:1,'.self::MOST_PLACES],
            'flight_no' => ['required', 'regex:/^[A-Z0-9]{3,8}$/'],
            'arrival_makkah_time' => ['required', 'date_format:Y-m-d H:i'],
            'airport' => ['required', 'regex:/^[A-Z]{3}$/'],
        ], ['regex' => __('":input" is not a valid value for :attribute.')]);

        if ($check->fails()) {
            throw new ImportFailed("{$where}: ".$check->errors()->first());
        }

        $office = $offices[mb_strtoupper((string) $row['office_code'])]
            ?? throw new ImportFailed("{$where}: ".__('There is no office with the code :code. The administrator adds offices.', ['code' => $row['office_code']]));

        return ['office_id' => $office->id, 'code' => $row['group_code'], 'capacity' => (int) $row['capacity'], 'flight_no' => $row['flight_no'], 'arrives_at_makkah' => $row['arrival_makkah_time'].':00', 'airport' => $row['airport']];
    }
}
