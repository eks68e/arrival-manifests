<?php

namespace App\Http\Controllers;

use App\Audit\XlsxFile;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\User;
use App\Reports\ArrivalsFilter;
use App\Reports\ArrivalsReport;
use App\Reports\Indicators;
use App\Reports\OfficeSummary;
use App\Reports\QualityPeople;
use App\Reports\QualityReport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** The two reports. Operations sees all offices, an office only itself, and administrators neither. */
class ReportController extends Controller
{
    /** Who arrives when, and who is not counted yet. A card for each office opens its flights; a person with one office sees them at once. */
    public function arrivals(Request $request): View
    {
        Gate::authorize('viewAny', ManifestImport::class);
        $offices = $this->offices($request->user());
        $chosen = $this->chosen($request, $offices);
        $filter = $this->arrivalsFilter($request);
        $report = new ArrivalsReport($request->user(), filter: $filter);

        return view('reports.arrivals', [
            'report' => $report,
            'offices' => $offices,
            'chosen' => $chosen,
            'details' => $chosen && $offices->count() > 1 ? new ArrivalsReport($request->user(), $chosen, $filter) : $report,
        ]);
    }

    /** The numbers of all offices, the people behind them, and what was changed in the file of the chosen office. A person with one office sees its details at once. */
    public function quality(Request $request): View
    {
        Gate::authorize('viewAny', ManifestImport::class);

        $offices = $this->offices($request->user());
        $chosen = $this->chosen($request, $offices);
        $reports = $offices->map(fn (Office $office) => new QualityReport($office));

        $filters = $request->validate(['state' => ['nullable', 'string', 'max:20'], 'problem' => ['nullable', 'string', 'max:40'], 'flight' => ['nullable', 'string', 'max:20'], 'q' => ['nullable', 'string', 'max:100']]);

        return view('reports.quality', [
            'reports' => $reports,
            'chosen' => $reports->first(fn (QualityReport $report) => $report->office === $chosen),
            'people' => new QualityPeople($offices, $chosen, $filters),
            'indicators' => new Indicators(($chosen ? collect([$chosen]) : $offices)->map(fn (Office $office) => new OfficeSummary($office))),
        ]);
    }

    /** The arrivals as a file, with the same numbers as the page and the same filters. */
    public function downloadArrivals(Request $request, string $format): Response
    {
        Gate::authorize('viewAny', ManifestImport::class);
        $chosen = $this->chosen($request, $this->offices($request->user()));
        $table = (new ArrivalsReport($request->user(), $chosen, $this->arrivalsFilter($request)))->table();

        return $this->file($format, 'arrivals-report', __('Arrivals'), $table['header'], $table['rows'], [30, 9, 12, 28, 12, 10, 12, 10, 20, 18, 20, 12]);
    }

    /** The data quality as a file. It names every row, where the page shortens long lists. */
    public function downloadQuality(Request $request, string $format): Response
    {
        Gate::authorize('viewAny', ManifestImport::class);
        $rows = $this->offices($request->user())->flatMap(fn (Office $office) => (new QualityReport($office))->table())->values()->all();

        return $this->file($format, 'data-quality-report', __('Data quality'), QualityReport::header(), $rows, [12, 28, 24, 30, 50, 34, 10, 60]);
    }

    private function arrivalsFilter(Request $request): ArrivalsFilter
    {
        return new ArrivalsFilter($request->validate([
            'q' => ['nullable', 'string', 'max:50'], 'airport' => ['nullable', 'string', 'max:10'], 'state' => ['nullable', 'string', 'max:20'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
        ]));
    }

    /**
     * The office whose card was clicked. The office of somebody else looks like one that does not exist.
     *
     * @param  Collection<int, Office>  $offices
     */
    private function chosen(Request $request, Collection $offices): ?Office
    {
        $code = $request->validate(['office' => ['nullable', 'string', 'max:20']])['office'] ?? null;
        $chosen = $code === null && $offices->count() === 1 ? $offices->first() : $offices->firstWhere('code', $code);
        abort_if($code !== null && $chosen === null, 404);

        return $chosen;
    }

    /**
     * The offices this person may see.
     *
     * @return Collection<int, Office>
     */
    private function offices(User $user): Collection
    {
        return Office::with('currentImport')->when($user->role?->belongsToOffice(), fn ($query) => $query->whereKey($user->office_id))->orderBy('number')->get()->toBase();
    }

    /**
     * CSV for other programs, Excel for reading.
     *
     * @param  list<string>  $header
     * @param  list<list<string|int>>  $rows
     * @param  list<int>  $widths
     */
    private function file(string $format, string $name, string $title, array $header, array $rows, array $widths): Response
    {
        if ($format === 'xlsx') {
            $file = new XlsxFile(app()->getLocale() === 'ar');
            $file->addSheet($title, $header, $rows, $widths);

            return $this->download($file->contents(), "{$name}.xlsx", 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }

        $csv = fopen('php://temp', 'r+');
        fwrite($csv, "\xEF\xBB\xBF"); // without this mark Excel shows Arabic as nonsense
        foreach ([$header, ...$rows] as $row) {
            fputcsv($csv, array_map($this->safeCell(...), $row), escape: '');
        }

        return $this->download((string) stream_get_contents($csv, offset: 0), "{$name}.csv", 'text/csv; charset=UTF-8');
    }

    /** Values come from the offices' files. Excel would run one that starts like a formula, so a quote stops it. */
    private function safeCell(string|int $value): string|int
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) && ! preg_match('/^[+-]?\d*$|^-$/', $value) ? "'{$value}" : $value;
    }

    /** Sends the content as a file with this name. */
    private function download(string $contents, string $name, string $type): Response
    {
        return response($contents, 200, ['Content-Type' => $type, 'Content-Disposition' => "attachment; filename=\"{$name}\""]);
    }
}
