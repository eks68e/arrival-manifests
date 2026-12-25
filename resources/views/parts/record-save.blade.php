{{-- Next to the values: what will change, the reason and the button. --}}
<section>
    @if (empty($new))<h2>{{ __('Before you save') }}</h2><ul class="diff" data-diff aria-live="polite"><li class="muted">{{ __('Nothing changed yet.') }}</li></ul>@endif
    <label for="record-reason">{{ __('Reason') }}</label>
    <div class="chips" data-reasons>@foreach ($reasons as $reason)<button type="button" class="chip" aria-pressed="false">{{ $reason }}</button>@endforeach</div>
    <textarea id="record-reason" name="reason" rows="2" maxlength="500" required placeholder="{{ __('Or write the reason') }}">{{ old('reason') }}</textarea>
    <button class="wide">{{ $button }}</button>
</section>
<script nonce="{{ $nonce }}">
    (() => {
        const form = document.currentScript.closest('form'), cards = form.querySelector('.cards'), list = form.querySelector('[data-diff]');
        const words = {{ Js::from(['none' => __('Nothing changed yet.'), 'empty' => __('empty'), 'write' => __('Write it like 1975-06-12'), 'bad' => __('This date is not possible'), 'good' => __('The date is possible'), 'short' => __('Must be valid until :date or later'), 'soon' => __('Accepted with a warning: less than :months months after arrival', ['months' => \App\Models\Group::PASSPORT_WARNING_MONTHS]), 'long' => __('Valid long enough after arrival')]) }};
        const names = [...form.querySelectorAll('.value-field')].map(box => ({ box, name: box.querySelector('[name]').name }));
        const raw = name => { const field = form.elements[name]; return (field instanceof RadioNodeList ? [...field].find(radio => radio.checked)?.value ?? '' : field.value).trim(); };
        // A choice is shown by its name, not by its code.
        const shown = (name, value) => {
            const field = form.elements[name];
            return (field instanceof RadioNodeList ? [...field].find(radio => value && radio.value === value)?.parentElement.textContent.trim()
                : field.options ? value && [...field.options].find(option => option.value === value)?.text : value) || words.empty;
        };
        const oldest = day => `${day.slice(0, 4) - {{ \App\Importing\RowCleaner::OLDEST_AGE }}}${day.slice(4, 10)}`; // the same limit as RowCleaner
        const isDate = text => /^\d{4}-\d{2}-\d{2}$/.test(text) && !isNaN(new Date(text)) && new Date(text).toISOString().startsWith(text);

        const look = () => {
            const changed = names.filter(({ box, name }) => raw(name) !== box.dataset.now);
            names.forEach(item => item.box.classList.toggle('changed', changed.includes(item)));
            list?.replaceChildren(...(changed.length ? changed.map(({ box, name }) => {
                const line = document.createElement('li'), add = (tag, text) => line.append(Object.assign(document.createElement(tag), { textContent: text, dir: tag === 'b' ? '' : 'auto' }), ' ');
                add('b', `${box.dataset.label}:`); add('del', shown(name, box.dataset.now)); add('ins', shown(name, raw(name)));
                return line;
            }) : [Object.assign(document.createElement('li'), { className: 'muted', textContent: words.none })]));

            const trip = form.elements.group ? form.elements.group.selectedOptions[0].dataset : cards.dataset;
            form.querySelectorAll('[data-check]').forEach(note => {
                const text = raw(note.dataset.check), box = note.closest('.value-field');
                const [tone, message] = !text ? ['', ''] : !isDate(text) ? ['wrong', text.length < 10 ? words.write : words.bad]
                    : note.dataset.check === 'birth_date' ? (text > (trip.arrival ?? new Date().toISOString()) || text < oldest(trip.arrival ?? new Date().toISOString()) ? ['wrong', words.bad] : ['right', words.good])
                    : !trip.until ? ['', ''] : text < trip.until ? ['wrong', words.short.replace(':date', `\u2066${trip.until}\u2069`)] : text < trip.safe ? ['soon', words.soon] : ['right', words.long];
                note.className = tone; note.textContent = message;
                box.classList.toggle('good', tone === 'right' && text !== box.dataset.now);
            });
        };
        form.addEventListener('input', look); look();

        form.querySelector('[data-reasons]').addEventListener('click', event => {
            const chip = event.target.closest('button');
            if (!chip) return;
            form.elements.reason.value = chip.textContent;
            form.querySelectorAll('[data-reasons] button').forEach(other => other.setAttribute('aria-pressed', other === chip));
        });
        const jump = document.querySelector('[data-jump]'), needed = form.querySelector('.value-field.need');
        if (!jump || !needed) return;
        jump.hidden = false;
        jump.addEventListener('click', () => {
            needed.closest('details')?.setAttribute('open', '');
            needed.scrollIntoView({ block: 'center' }); needed.querySelector('input:not([type=hidden]), select').focus({ preventScroll: true });
        });
    })();
</script>
