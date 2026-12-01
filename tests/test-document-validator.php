<?php

declare(strict_types=1);

use App\Validators\DocumentValidator;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectDocumentValidator(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectInvalidDocument(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException($message);
}

$validator = new DocumentValidator();
$valid = $validator->validate([
    'title' => '  Project guide  ',
    'content' => "Setup steps\nKeep plain text.",
    'category' => '  Work  ',
    'user_id' => '999',
]);
expectDocumentValidator(
    $valid === [
        'title' => 'Project guide',
        'content' => "Setup steps\nKeep plain text.",
        'category' => 'Work',
    ],
    'Validator did not normalize allowed fields or ignored ownership input.'
);

$optionalCategory = $validator->validate([
    'title' => 'Reference',
    'content' => 'Details',
    'category' => ' ',
]);
expectDocumentValidator($optionalCategory['category'] === null, 'Blank category was not normalized to NULL.');

expectInvalidDocument(
    static fn () => $validator->validate(['title' => ' ', 'content' => 'Body']),
    'Validator accepted an empty title.'
);
expectInvalidDocument(
    static fn () => $validator->validate(['title' => 'Valid', 'content' => " \n "]),
    'Validator accepted empty document content.'
);
expectInvalidDocument(
    static fn () => $validator->validate(['title' => [], 'content' => 'Body']),
    'Validator accepted a non-string title.'
);
expectInvalidDocument(
    static fn () => $validator->validate(['title' => 'Valid', 'content' => ['Body']]),
    'Validator accepted non-string content.'
);
expectInvalidDocument(
    static fn () => $validator->validate(['title' => 'Valid', 'content' => 'Body', 'category' => new stdClass()]),
    'Validator accepted a non-string category.'
);
expectInvalidDocument(
    static fn () => $validator->validate([
        'title' => str_repeat('é', 181),
        'content' => 'Body',
    ]),
    'Validator accepted a title beyond the character limit.'
);
expectInvalidDocument(
    static fn () => $validator->validate([
        'title' => 'Valid',
        'content' => str_repeat('x', 100001),
    ]),
    'Validator accepted content beyond the character limit.'
);
expectInvalidDocument(
    static fn () => $validator->validate([
        'title' => 'Valid',
        'content' => 'Body',
        'category' => str_repeat('x', 81),
    ]),
    'Validator accepted a category beyond the character limit.'
);
expectInvalidDocument(
    static fn () => $validator->validate(['title' => "\xB1", 'content' => 'Body']),
    'Validator accepted invalid UTF-8 input.'
);

$listOptions = $validator->validateListOptions([
    'search' => '  100% setup  ',
    'category' => 'category:Work',
    'page' => '3',
]);
expectDocumentValidator(
    $listOptions['search'] === '100% setup'
        && $listOptions['category'] === 'Work'
        && !$listOptions['uncategorized']
        && $listOptions['category_selection'] === 'category:Work'
        && $listOptions['page'] === 3
        && $listOptions['offset'] === 40,
    'List filters were not normalized into an owner-safe query shape.'
);
expectDocumentValidator(
    $validator->validateListOptions(['search' => ' ', 'category' => ''])['category_selection'] === 'all',
    'Empty search or category filter was not normalized to the all-documents view.'
);
expectDocumentValidator(
    $validator->validateListOptions(['category' => 'uncategorized'])['uncategorized'],
    'Uncategorized filter was not accepted.'
);
expectDocumentValidator(
    $validator->validatePinned('1') && !$validator->validatePinned('0'),
    'Pin state values were not parsed correctly.'
);

expectInvalidDocument(
    static fn () => $validator->validateListOptions(['search' => str_repeat('x', 101)]),
    'Validator accepted a search query beyond 100 characters.'
);
expectInvalidDocument(
    static fn () => $validator->validateListOptions(['search' => ['term']]),
    'Validator accepted a non-string search query.'
);
expectInvalidDocument(
    static fn () => $validator->validateListOptions(['category' => 'Work']),
    'Validator accepted a category selection without the category prefix.'
);
expectInvalidDocument(
    static fn () => $validator->validateListOptions(['category' => 'category:' . str_repeat('x', 81)]),
    'Validator accepted a category filter beyond 80 characters.'
);
expectInvalidDocument(
    static fn () => $validator->validateListOptions(['page' => '1000001']),
    'Validator accepted a page beyond the bounded listing range.'
);
expectInvalidDocument(
    static fn () => $validator->validatePinned(['1']),
    'Validator accepted an array as the requested pin state.'
);

fwrite(STDOUT, "Document validator tests passed.\n");
