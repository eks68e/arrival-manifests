{{--
    The arrivals on the first page. A click on a number, a day or an office narrows all the others.
    Every number is added up from the table rows below, so the panel can never disagree with the table.
--}}
@php
    $labels = \App\Reports\ArrivalsReport::labels();
    $notes = ['arriving' => __('Counted as arriving'), 'unapproved' => __('Fine, but the list is not approved'), 'waiting' => __('Open question, not counted'), 'refused' => __('Breaks a rule, not counted')];
    $offices = $arrivals->flights->map(fn ($flight) => $flight['group']->office)->unique('id')->sortBy('number');
    $dayName = fn (string $date, string $format) => \Illuminate\Support\Carbon::parse($date)->translatedFormat($format);
    $everyone = max(1, array_sum($arrivals->totals));
@endphp
<section class="panel" id="arrivals">
    <div class="head"><div><h2>{{ __('Arrivals') }}</h2><p class="muted">{{ __('Click a number, a day or an office to narrow the rest.') }}</p></div>
        <a href="{{ route('reports.arrivals') }}">{{ __('Full report') }}</a></div>
    @if ($offices->count() > 1)
        <div class="chips" role="group" aria-label="{{ __('Office') }}"><button type="button" class="chip" data-office="" aria-pressed="true">{{ __('All offices') }}</button>@foreach ($offices as $office)<button type="button" class="chip" data-office="{{ $office->id }}" aria-pressed="false">{{ __($office->name) }}</button>@endforeach</div>
    @endif
    <div class="kpis" role="group" aria-label="{{ __('State') }}">
        @foreach ($arrivals->totals as $state => $total)
            <button type="button" class="kpi" data-state="{{ $state }}" aria-pressed="false">
                <span class="label"><i class="dot c-{{ $state }}"></i>{{ $labels[$state] }}</span>
                <span class="number" data-number>{{ $total }}</span><span class="share"><span data-share>{{ round($total * 100 / $everyone) }}</span>%</span>
                <span class="meter" aria-hidden="true"><i class="c-{{ $state }}" data-bar style="width: {{ $total * 100 / $everyone }}%"></i></span>
                <span class="note">{{ $notes[$state] }}</span></button>
        @endforeach
    </div>
    <div class="days" data-days role="group" aria-label="{{ __('Arrival day (Makkah)') }}">
        @foreach ($arrivals->days() as $date => $flights)
            <button type="button" class="day-column" data-day="{{ $date }}" aria-pressed="false"><b data-total></b><span class="pile" data-stack></span><span class="day-name">{{ $dayName($date, 'j M') }}</span></button>
        @endforeach
    </div>
    <div class="found-line"><p aria-live="polite" data-summary></p><button type="button" class="plain" data-reset hidden>{{ __('Show everything') }}</button></div>
    <div class="scroll flat"><table>
        <thead><tr><th scope="col">{{ __('Arrival (Makkah time)') }}</th><th scope="col">{{ __('Office') }}</th><th scope="col">{{ __('Flight') }}</th><th scope="col" class="n">{{ __('Places') }}</th>@foreach ($labels as $state => $label)<th scope="col" class="n" data-column="{{ $state }}">{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($arrivals->flights as $flight)
                @php($group = $flight['group'])
                <tr data-row data-date="{{ $group->arrivalDate() }}" data-office="{{ $group->office_id }}" data-counts="{{ json_encode($flight['counts']) }}">
                    <td class="short">{{ $dayName($group->arrivalDate(), 'j F') }} <bdi class="muted">{{ substr($group->arrival(), 11) }}</bdi></td><td>{{ __($group->office->name) }}</td>
                    <td class="short"><a href="{{ route('flights.show', $group) }}"><bdi>{{ $group->flight_no }}</bdi></a> <small class="muted">{{ $group->airportName() }}</small></td><td class="n">{{ $group->capacity }}</td>
                    @foreach ($flight['counts'] as $state => $count)<td @class(['n', 'muted' => ! $count]) data-column="{{ $state }}">{{ $count }}</td>@endforeach</tr>
            @endforeach
            @foreach ($arrivals->withoutFlightByOffice as $officeId => $counts)
                @if (array_sum($counts))
                    <tr data-row data-date="" data-office="{{ $officeId }}" data-counts="{{ json_encode($counts) }}"><td class="muted">{{ __('No flight yet') }}</td><td>{{ __($offices->firstWhere('id', $officeId)?->name ?? '-') }}</td><td class="muted">{{ __('The group is not known') }}</td><td class="n">-</td>
                        @foreach ($counts as $state => $count)<td @class(['n', 'muted' => ! $count]) data-column="{{ $state }}">{{ $count }}</td>@endforeach</tr>
                @endif
            @endforeach
        </tbody>
    </table></div>
</section>
<script nonce="{{ $nonce }}">
    (() => {
        const panel = document.getElementById('arrivals'), all = selector => [...panel.querySelectorAll(selector)];
        const rows = all('[data-row]').map(row => ({ row, date: row.dataset.date, office: row.dataset.office, counts: JSON.parse(row.dataset.counts) }));
        const names = @json($labels), states = Object.keys(names), chosen = { state: '', day: '', office: '' };
        const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
        const add = (list, state) => list.reduce((sum, item) => sum + item.counts[state], 0);
        const fits = (item, ...keys) => keys.every(key => !chosen[key] || item[key === 'day' ? 'date' : key] === chosen[key]);

        const count = (element, to) => {
            const from = Number(element.textContent) || 0, start = performance.now();
            if (calm || from === to) { element.textContent = to; return; }
            const step = now => { const part = Math.min(1, (now - start) / 350); element.textContent = Math.round(from + (to - from) * part); if (part < 1 && element.dataset.to === String(to)) requestAnimationFrame(step); };
            element.dataset.to = to; requestAnimationFrame(step);
        };

        const draw = () => {
            const people = rows.filter(item => fits(item, 'day', 'office'));
            const everyone = Math.max(1, states.reduce((sum, state) => sum + add(people, state), 0));
            all('.kpi').forEach(card => {
                const total = add(people, card.dataset.state), share = total * 100 / everyone;
                count(card.querySelector('[data-number]'), total);
                card.querySelector('[data-share]').textContent = Math.round(share);
                card.querySelector('[data-bar]').style.width = `${share}%`;
                card.setAttribute('aria-pressed', chosen.state === card.dataset.state);
            });

            const shown = chosen.state ? [chosen.state] : states;
            const columns = all('[data-day]').map(column => {
                const list = rows.filter(item => item.date === column.dataset.day && fits(item, 'office'));
                return { column, list, total: shown.reduce((sum, state) => sum + add(list, state), 0) };
            });
            const top = Math.max(1, ...columns.map(item => item.total));
            columns.forEach(({ column, list, total }) => {
                column.hidden = !list.length;
                column.querySelector('[data-total]').textContent = total;
                column.querySelector('[data-stack]').replaceChildren(...shown.filter(state => add(list, state)).map(state => {
                    const part = document.createElement('i'); part.className = `c-${state}`; part.style.height = `${add(list, state) * 100 / top}%`; return part;
                }));
                column.dataset.tip = states.map(state => `${names[state]}: ${add(list, state)}`).join('\n');
                column.setAttribute('aria-label', `${column.querySelector('.day-name').textContent}. ${column.dataset.tip.replaceAll('\n', ', ')}`);
                column.setAttribute('aria-pressed', chosen.day === column.dataset.day);
            });

            all('.chip').forEach(chip => chip.setAttribute('aria-pressed', chosen.office === chip.dataset.office));
            let visible = 0;
            rows.forEach(item => { item.row.hidden = !(fits(item, 'day', 'office') && (!chosen.state || item.counts[chosen.state])); visible += !item.row.hidden && item.date !== ""; });
            all('[data-column]').forEach(cell => cell.classList.toggle('dim', chosen.state !== '' && cell.dataset.column !== chosen.state));
            const parts = [chosen.day && all('[data-day]').find(column => column.dataset.day === chosen.day).querySelector('.day-name').textContent, chosen.office && all('.chip').find(chip => chip.dataset.office === chosen.office).textContent, names[chosen.state]].filter(Boolean);
            panel.querySelector('[data-summary]').textContent = (parts.length ? parts.join(' - ') : @json(__('All flights'))) + ` (${visible})`;
            panel.querySelector('[data-reset]').hidden = !parts.length;
        };

        // A second click on the same thing takes the choice away again.
        const choose = (key, value) => { chosen[key] = chosen[key] === value ? '' : value; if (key === 'office') chosen.day = ''; draw(); };
        all('.kpi').forEach(card => card.addEventListener('click', () => choose('state', card.dataset.state)));
        all('[data-day]').forEach(column => column.addEventListener('click', () => choose('day', column.dataset.day)));
        all('.chip').forEach(chip => chip.addEventListener('click', () => choose('office', chip.dataset.office)));
        panel.querySelector('[data-reset]').addEventListener('click', () => { chosen.state = chosen.day = chosen.office = ''; draw(); });
        draw();
    })();
</script>
