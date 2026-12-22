<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - {{ __('Arrival Manifests') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font: 15px/1.5 "Segoe UI", Tahoma, system-ui, sans-serif; background: #f4f6f7; color: #1b2429; margin: 0; }
        header { background: #12403a; padding: 14px 24px; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        header button { background: transparent; border: 1px solid #8fb5ae; padding: 4px 12px; font-weight: 400; }
        header a { color: #fff; font-weight: 600; font-size: 17px; text-decoration: none; }
        header .nav { font-weight: 400; font-size: 15px; margin-inline-end: auto; text-decoration: underline; }
        main { max-width: 1160px; margin: 0 auto; padding: 24px; }
        h1 { font-size: 24px; margin: 0 0 4px; } h2 { font-size: 17px; margin: 0 0 12px; }
        a { color: #0b6b5d; } .muted { color: #5b6870; }
        section { background: #fff; border: 1px solid #dce2e5; border-radius: 6px; padding: 18px; margin-top: 18px; }
        .scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; } th, td { text-align: start; padding: 8px 10px; border-bottom: 1px solid #e7ebed; vertical-align: top; }
        th { font-weight: 600; color: #46535a; font-size: 13px; } td.n, th.n { text-align: end; font-variant-numeric: tabular-nums; }
        .two { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 18px; } .two section { margin-top: 0; } .two { margin-top: 18px; }
        .tag { display: inline-block; padding: 1px 8px; border-radius: 4px; font-size: 13px; white-space: nowrap; }
        .accepted { background: #dcf1e4; color: #14532d; } .fixed { background: #dbeafb; color: #17406d; } .waiting { background: #fdeec8; color: #6b4700; }
        .refused { background: #fbdcdc; color: #7c1d1d; } .duplicate { background: #e6e9eb; color: #3c474d; }
        .problem { background: #fdeec8; color: #6b4700; } .format, .unchanged, .not_given { background: #eef1f2; color: #46535a; } .unexplained { background: #7c1d1d; color: #fff; }
        .audit { min-width: 860px; }
        form.row { display: flex; flex-wrap: wrap; gap: 12px; align-items: end; } label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 4px; }
        select, input { font: inherit; padding: 7px 9px; border: 1px solid #b6c0c5; border-radius: 4px; background: #fff; max-width: 100%; }
        button { font: inherit; font-weight: 600; padding: 8px 16px; border: 0; border-radius: 4px; background: #0b6b5d; color: #fff; cursor: pointer; }
        .notice { padding: 10px 14px; border-radius: 6px; margin-bottom: 16px; } .ok { background: #dcf1e4; } .bad { background: #fbdcdc; }
        .pagination { display: flex; gap: 12px; list-style: none; padding: 0; }
        pre { white-space: pre-wrap; overflow-wrap: anywhere; margin: 0; font-size: 13px; }
        .short { white-space: nowrap; }
        .value { white-space: pre-wrap; overflow-wrap: anywhere; }
    </style>
</head>
<body>
    <header>
        <a href="{{ route('imports.index') }}">{{ __('Arrival Manifests') }}</a>
        <a class="nav" href="{{ route('audit.index') }}">{{ __('Audit log') }}</a>
        @foreach (\App\Http\Middleware\SetLocale::LOCALES as $code => $language)
            @if ($code !== app()->getLocale())
                <form method="post" action="{{ route('language', $code) }}">@csrf<button lang="{{ $code }}">{{ $language }}</button></form>
            @endif
        @endforeach
    </header>
    <main>
        @if (session('message'))<div class="notice ok" role="status">{{ session('message') }}</div>@endif
        @if ($errors->any())<div class="notice bad" role="alert">{{ $errors->first() }}</div>@endif
        @yield('content')
    </main>
</body>
</html>
