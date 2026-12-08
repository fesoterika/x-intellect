<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HeaderLogo;
use App\Models\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class HeaderLogoController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'logo_name' => ['required', 'string', 'max:80'],
            'logo_file' => ['required', 'image', Media::mimetypesRule('image'), 'max:2048', 'dimensions:max_width=2048,max_height=2048'],
        ], [
            'logo_file.image' => 'Загрузите изображение в формате PNG, WebP, JPEG или GIF.',
            'logo_file.mimetypes' => 'Для логотипа подходят PNG, WebP, JPEG и GIF.',
            'logo_file.max' => 'Файл логотипа должен весить не больше 2 МБ.',
            'logo_file.dimensions' => 'Размер логотипа должен быть не больше 2048 × 2048 пикселей.',
        ], [
            'logo_file' => 'файл логотипа',
            'logo_name' => 'название логотипа',
        ]);

        $path = $data['logo_file']->store('header-logos', 'public');
        if ($path === false) {
            throw ValidationException::withMessages(['logo_file' => 'Не удалось сохранить файл логотипа.']);
        }

        try {
            HeaderLogo::create(['name' => $data['logo_name'], 'path' => $path]);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);

            throw $exception;
        }

        return redirect()->route('admin.menu.index')->with('status', 'Логотип добавлен в список.');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'logo' => ['required', 'string', Rule::in(array_keys(HeaderLogo::choices()))],
        ], [
            'logo.required' => 'Выберите логотип шапки.',
            'logo.in' => 'Выберите логотип из списка.',
        ]);

        HeaderLogo::setActiveKey($data['logo']);

        return redirect()->route('admin.menu.index')->with('status', 'Логотип шапки сохранён.');
    }
}
