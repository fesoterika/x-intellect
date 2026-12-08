<div class="mb-4 space-y-4 rounded-lg bg-white p-4 shadow sm:p-6">
    <form method="POST" action="{{ route('admin.menu.logo.update') }}" class="space-y-3">
        @csrf
        @method('PUT')
        <fieldset>
            <legend class="mb-2 text-sm font-medium text-gray-700">Логотип шапки</legend>
            <div class="flex flex-wrap gap-3">
                @foreach ($headerLogos as $key => $logo)
                    <label class="flex min-w-0 max-w-full cursor-pointer items-center gap-3 rounded-md border border-gray-200 px-3 py-2 text-sm text-gray-700">
                        <input type="radio" name="logo" value="{{ $key }}" @checked($activeHeaderLogo === $key) required
                               class="shrink-0 border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <x-header-logo :logo="$logo" />
                        <span class="min-w-0 break-words">{{ $logo['name'] }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Сохранить логотип</button>
    </form>

    <details class="border-t border-gray-200 pt-3" @if ($errors->has('logo_name') || $errors->has('logo_file')) open @endif>
        <summary class="w-fit cursor-pointer text-sm font-medium text-indigo-700">Добавить логотип</summary>
        <form method="POST" action="{{ route('admin.menu.logo.store') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-end gap-3">
            @csrf
            <div class="w-full sm:w-48">
                <label for="header-logo-name" class="mb-1 block text-sm font-medium text-gray-700">Название</label>
                <input id="header-logo-name" type="text" name="logo_name" value="{{ old('logo_name') }}" maxlength="80" required class="w-full rounded-md border-gray-300">
            </div>
            <div class="w-full sm:flex-1">
                <label for="header-logo-file" class="mb-1 block text-sm font-medium text-gray-700">Изображение</label>
                <input id="header-logo-file" type="file" name="logo_file" accept="image/png,image/webp,image/jpeg,image/gif" aria-describedby="header-logo-formats" required class="w-full text-sm text-gray-700">
                <p id="header-logo-formats" class="mt-1 text-xs text-gray-500">PNG, WebP, JPEG или GIF до 2 МБ и 2048 × 2048 px.</p>
            </div>
            <button type="submit" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Загрузить</button>
        </form>
    </details>
</div>
