{{-- The other half of the pages before logging in. --}}
<div class="login-story">
    <svg viewBox="0 0 640 330" aria-hidden="true">
        <g class="grid"><path d="M0 60H640M0 130H640M0 200H640M0 270H640M90 0V330M210 0V330M330 0V330M450 0V330M570 0V330"/></g>
        <g class="paths"><path d="M80 45C130 60 190 120 222 190"/><path d="M430 85C360 80 270 120 222 190"/><path d="M590 285C480 180 320 150 222 190"/><path class="soft" d="M430 85C340 60 240 95 205 148"/></g>
        <g class="from"><circle cx="80" cy="45" r="5"/><circle cx="430" cy="85" r="5"/><circle cx="590" cy="285" r="5"/></g>
        <g class="to"><circle cx="222" cy="190" r="16"/><circle cx="222" cy="190" r="6"/><circle cx="205" cy="148" r="5"/></g>
        <text x="222" y="228" text-anchor="middle">{{ __('Jeddah') }}</text><text x="190" y="138" text-anchor="end" direction="ltr">{{ __('Madinah') }}</text>
    </svg>
    <h2>{{ __('Pilgrim arrivals, organised from the first list to the last flight') }}</h2>
    <ul>
        <li>@include('parts.icon', ['name' => 'upload']) {{ __('Upload the list of your office, and the system checks it for you.') }}</li>
        <li>@include('parts.icon', ['name' => 'check']) {{ __('Follow the list step by step until it is approved.') }}</li>
        <li>@include('parts.icon', ['name' => 'plane']) {{ __('Know who arrives, on which flight and when, in Makkah time.') }}</li>
    </ul>
</div>
