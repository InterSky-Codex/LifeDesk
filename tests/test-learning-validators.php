<?php

declare(strict_types=1);

use App\Helpers\LearningSlug;
use App\Validators\LearningCategoryValidator;
use App\Validators\LearningMaterialValidator;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectLearningValidator(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectInvalidLearningInput(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException($message);
}

$categoryValidator = new LearningCategoryValidator();
$existingCategory = ['Study Guides' => '8'];
$nameExists = static function (string $name, int|string|null $excludeId) use (&$existingCategory): bool {
    if (!isset($existingCategory[$name])) {
        return false;
    }

    return $excludeId === null || (string) $existingCategory[$name] !== (string) $excludeId;
};

$category = $categoryValidator->validate([
    'name' => "\u{00A0} Science \t\t Fiction \u{2003}",
    'id' => 999,
], $nameExists);
expectLearningValidator($category === ['name' => 'Science Fiction'], 'Category whitespace was not normalized or unapproved fields were retained.');

expectLearningValidator(
    $categoryValidator->validate(['name' => 'Study Guides'], $nameExists, 8) === ['name' => 'Study Guides'],
    'Updating a category was incorrectly treated as a duplicate of itself.'
);
expectInvalidLearningInput(
    static fn () => $categoryValidator->validate(['name' => 'Study Guides'], $nameExists),
    'A duplicate category name was accepted on create.'
);
expectInvalidLearningInput(
    static fn () => $categoryValidator->validate(['name' => ' '], $nameExists),
    'An empty category name was accepted.'
);
expectInvalidLearningInput(
    static fn () => $categoryValidator->validate(['name' => str_repeat('é', 101)], $nameExists),
    'An overlong category name was accepted.'
);
expectInvalidLearningInput(
    static fn () => $categoryValidator->validate(['name' => ['not text']], $nameExists),
    'A non-string category name was accepted.'
);
expectInvalidLearningInput(
    static fn () => $categoryValidator->validate(['name' => 'Valid'], $nameExists, '0; DROP TABLE'),
    'An invalid category ID exclusion was accepted.'
);

$slugger = new LearningSlug();
$materialValidator = new LearningMaterialValidator();
$articleInput = [
    'type' => 'article',
    'title' => '  Café & Learning  ',
    'description' => '  A short guide.  ',
    'article_content' => "Plain text.\nSecond line.",
    'status' => 'draft',
    'created_by' => 999,
    'published_at' => '1999-01-01 00:00:00',
];
$article = $materialValidator->validate($articleInput);
expectLearningValidator(
    $article === [
        'category_id' => null,
        'type' => 'article',
        'status' => 'draft',
        'title' => 'Café & Learning',
        'slug' => 'cafe-learning',
        'description' => 'A short guide.',
        'article_content' => "Plain text.\nSecond line.",
        'source_url' => null,
        'youtube_video_id' => null,
    ],
    'Article validation failed to normalize data or discard caller-controlled metadata: ' . var_export($article, true)
);
expectLearningValidator(
    $slugger->withSuffix($article['slug'], 2) === 'cafe-learning-2'
        && $slugger->validate($slugger->fromTitle('Café 101')) === 'cafe-101',
    'Slug generation or suffix handling did not produce safe ASCII slugs.'
);

$unchangedTitle = $materialValidator->validate(
    [...$articleInput, 'slug' => 'a-different-slug'],
    ['title' => 'Café & Learning', 'slug' => 'stable-slug']
);
expectLearningValidator($unchangedTitle['slug'] === 'stable-slug', 'Updating unchanged title did not preserve its existing slug.');

$changedTitle = $materialValidator->validate([
    ...$articleInput,
    'title' => 'Updated title',
    'slug' => '',
]);
expectLearningValidator($changedTitle['slug'] === 'updated-title', 'Changing a title without a supplied slug did not generate a new slug.');

$youtubeId = 'AbC123_-xyz';
$wwwYoutube = $materialValidator->validate([
    'type' => 'youtube',
    'title' => 'www YouTube lesson',
    'description' => 'Official video.',
    'source_url' => 'https://www.youtube.com/watch?v=' . $youtubeId,
    'youtube_video_id' => $youtubeId,
]);
expectLearningValidator(
    $wwwYoutube['source_url'] === 'https://www.youtube.com/watch?v=' . $youtubeId,
    'The www.youtube.com hostname was not accepted as an official YouTube host.'
);
$youtubeInputs = [
    'https://www.youtube.com/watch?v=' . $youtubeId,
    'https://youtu.be/' . $youtubeId,
    'https://m.youtube.com/shorts/' . $youtubeId,
    'https://youtube.com/embed/' . $youtubeId,
];
foreach ($youtubeInputs as $url) {
    $youtube = $materialValidator->validate([
        'type' => 'youtube',
        'title' => 'Tutorial',
        'description' => 'Video resource',
        'source_url' => $url,
        'youtube_video_id' => $youtubeId,
    ]);
    expectLearningValidator(
        $youtube['source_url'] === $url && $youtube['youtube_video_id'] === $youtubeId,
        'A supported official YouTube URL was not validated.'
    );
}

$external = $materialValidator->validate([
    'type' => 'external_resource',
    'title' => 'External reading',
    'description' => 'Reference link',
    'source_url' => 'https://example.test/guide?q=learning',
    'category_id' => '18446744073709551615',
]);
expectLearningValidator(
    $external['source_url'] === 'https://example.test/guide?q=learning'
        && $external['category_id'] === '18446744073709551615',
    'External resource URL or unsigned BIGINT category ID was not preserved safely.'
);

expectLearningValidator(
    $materialValidator->validateStatus('published') === 'published'
        && $materialValidator->validateStatus('draft') === 'draft',
    'A supported publication status was rejected.'
);
expectInvalidLearningInput(
    static fn () => $materialValidator->validatePublicListOptions(['status' => 'draft']),
    'A public listing accepted a draft status filter.'
);
expectLearningValidator(
    $materialValidator->validateAdminListOptions(['status' => 'draft', 'page' => '3'])['offset'] === 40,
    'Admin filters or bounded pagination were not normalized.'
);
expectInvalidLearningInput(
    static fn () => $materialValidator->validateAdminListOptions(['status' => 'archived']),
    'An unsupported admin publication filter was accepted.'
);

foreach ([
    ['type' => 'video'],
    ['type' => 'article', 'article_content' => '  '],
    ['type' => 'article', 'article_content' => '<script>alert(1)</script>'],
    ['type' => 'article', 'article_content' => '<b>formatted</b>'],
    ['type' => 'article', 'article_content' => str_repeat('x', 100001)],
    ['type' => 'article', 'article_content' => 'Text', 'source_url' => 'https://example.test'],
    ['type' => 'youtube', 'source_url' => 'https://youtube.com/watch?v=' . $youtubeId],
    ['type' => 'youtube', 'source_url' => 'javascript:alert(1)', 'youtube_video_id' => $youtubeId],
    ['type' => 'youtube', 'source_url' => 'https://youtube.com.evil.test/watch?v=' . $youtubeId, 'youtube_video_id' => $youtubeId],
    ['type' => 'youtube', 'source_url' => 'https://youtube.com/watch?v=' . $youtubeId . '&v=' . $youtubeId, 'youtube_video_id' => $youtubeId],
    ['type' => 'youtube', 'source_url' => 'https://youtube.com/watch?v=' . $youtubeId, 'youtube_video_id' => 'short'],
    ['type' => 'youtube', 'source_url' => 'https://user@youtube.com/watch?v=' . $youtubeId, 'youtube_video_id' => $youtubeId],
    ['type' => 'youtube', 'source_url' => 'https://youtube.com:8443/watch?v=' . $youtubeId, 'youtube_video_id' => $youtubeId],
    ['type' => 'external_resource', 'source_url' => 'javascript:alert(1)'],
    ['type' => 'external_resource', 'source_url' => 'data:text/html,hi'],
    ['type' => 'external_resource', 'source_url' => 'file:///etc/passwd'],
    ['type' => 'external_resource', 'source_url' => 'ftp://example.test/file'],
    ['type' => 'external_resource', 'source_url' => 'https://user:pass@example.test/private'],
    ['type' => 'external_resource', 'source_url' => 'not a URL'],
    ['type' => 'external_resource', 'source_url' => 'https://example.test/' . str_repeat('a', 2050)],
    ['type' => 'external_resource', 'source_url' => 'https://example.test', 'article_content' => 'unexpected'],
    ['type' => 'external_resource', 'source_url' => 'https://example.test', 'youtube_video_id' => $youtubeId],
    ['type' => 'article', 'status' => 'unpublished', 'article_content' => 'Text'],
    ['type' => 'article', 'slug' => 'bad slug', 'article_content' => 'Text'],
    ['type' => 'article', 'title' => ' ', 'article_content' => 'Text'],
    ['type' => 'article', 'description' => str_repeat('d', 501), 'article_content' => 'Text'],
    ['type' => 'article', 'category_id' => '18446744073709551616', 'article_content' => 'Text'],
    ['type' => 'article', 'title' => ['not text'], 'article_content' => 'Text'],
    ['type' => 'article', 'article_content' => ['not text']],
] as $invalidFields) {
    $input = [
        'type' => $invalidFields['type'],
        'title' => $invalidFields['title'] ?? 'Valid title',
        'description' => $invalidFields['description'] ?? 'Valid description',
        'article_content' => $invalidFields['article_content'] ?? null,
        'source_url' => $invalidFields['source_url'] ?? null,
        'youtube_video_id' => $invalidFields['youtube_video_id'] ?? null,
        'status' => $invalidFields['status'] ?? 'draft',
        'slug' => $invalidFields['slug'] ?? null,
        'category_id' => $invalidFields['category_id'] ?? null,
    ];
    expectInvalidLearningInput(
        static fn () => $materialValidator->validate($input),
        'Learning material validator accepted invalid type-specific or bounded input.'
    );
}

foreach ([
    ['search' => str_repeat('x', 101)],
    ['type' => 'article; DROP TABLE learning_materials'],
    ['category_id' => '0'],
    ['page' => '1000001'],
    ['page_size' => '101'],
] as $invalidOptions) {
    expectInvalidLearningInput(
        static fn () => $materialValidator->validatePublicListOptions($invalidOptions),
        'Learning material validator accepted an invalid listing filter.'
    );
}

expectInvalidLearningInput(
    static fn () => $slugger->fromTitle('***'),
    'Slug generation accepted a title with no slug-safe characters.'
);

fwrite(STDOUT, "Learning validators tests passed.\n");
