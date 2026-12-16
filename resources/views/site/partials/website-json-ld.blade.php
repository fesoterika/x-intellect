@php
    $websiteUrl = rtrim(config('app.url'), '/').'/';
    $websiteJsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        '@id' => $websiteUrl.'#website',
        'name' => 'X-Intellect',
        'alternateName' => ['Х-Интеллект', 'X-Интеллект'],
        'description' => 'Русскоязычный архив проекта Александра Глаза. История сообщества «Сфера Разума», книги, статьи, записи курсов и сеансов ченнелинга, публикации о проекте X-Intellect.',
        'url' => $websiteUrl,
        'inLanguage' => 'ru',
        'sameAs' => [
            'https://t.me/x_intellect',
            'https://vk.ru/xintellect',
            'https://vk.com/xintellect',
        ],
    ];
@endphp
<link rel="describedby" href="/llms.txt" type="text/plain">
<script type="application/ld+json">{!! json_encode($websiteJsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}</script>
