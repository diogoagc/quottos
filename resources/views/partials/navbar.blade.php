<header class="border-b border-white/10 bg-slate-900/70 backdrop-blur">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 items-center justify-between">

            <a href="{{ route('home') }}" class="text-xl font-bold tracking-tight">
                {{ config('app.name') }}
            </a>

            <nav class="hidden md:flex items-center gap-6 text-sm text-slate-300">
                <a href="{{ route('home') }}" class="hover:text-white">Home</a>
                <a href="#" class="hover:text-white">Dashboard</a>
                <a href="#" class="hover:text-white">Settings</a>
            </nav>

            <a href="#"
               class="rounded-xl bg-white px-4 py-2 text-sm font-medium text-slate-950 hover:bg-slate-200">
                Get Started
            </a>

        </div>
    </div>
</header>