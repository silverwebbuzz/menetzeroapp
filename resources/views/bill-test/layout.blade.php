<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Bill reading test') · MENetZero</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🌱</text></svg>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['Inter', 'system-ui', 'sans-serif'] } } } };
    </script>
</head>
<body class="bg-slate-50 text-slate-800 font-sans antialiased">
    <header class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-4 flex items-center justify-between gap-4">
            <a href="{{ route('bill-test.index', $link->token) }}" class="flex items-center gap-3">
                <img src="{{ asset('images/menetzero.svg') }}" alt="MENetZero" class="h-7 w-auto">
                <span class="hidden sm:inline text-sm font-medium text-slate-500 border-l border-slate-200 pl-3">AI bill reading · test</span>
            </a>
            <span class="text-sm text-slate-500 truncate">For {{ $link->name }}</span>
        </div>
    </header>

    <main class="max-w-6xl mx-auto px-4 sm:px-6 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</div>
        @endif

        @yield('content')
    </main>

    <footer class="max-w-6xl mx-auto px-4 sm:px-6 pb-10 text-xs text-slate-400">
        Test page. Uploaded bills are stored privately by MENetZero to check and improve bill reading. Nothing here is added to an emissions inventory.
    </footer>

    @stack('scripts')
</body>
</html>
