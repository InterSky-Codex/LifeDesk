<?php

declare(strict_types=1);

namespace App\Helpers;

use InvalidArgumentException;
use RuntimeException;

final class LearningSlug
{
    public const MAX_LENGTH = 220;

    public function fromTitle(string $title): string
    {
        if (!mb_check_encoding($title, 'UTF-8')) {
            throw new InvalidArgumentException('A material title must be valid UTF-8.');
        }

        $title = strtr(trim($title), [
            'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A',
            'Æ' => 'AE', 'Ç' => 'C', 'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ð' => 'D', 'Ñ' => 'N',
            'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O',
            'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ý' => 'Y', 'Þ' => 'TH',
            'ß' => 'ss', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'å' => 'a', 'æ' => 'ae', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e',
            'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ð' => 'd',
            'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ø' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y',
            'þ' => 'th', 'ÿ' => 'y', 'Œ' => 'OE', 'œ' => 'oe',
        ]);
        $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title);
        if ($transliterated === false) {
            throw new RuntimeException('Unable to normalize the material title.');
        }

        $slug = strtolower($transliterated);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        if (!is_string($slug)) {
            throw new RuntimeException('Unable to normalize the material title.');
        }

        $slug = trim(substr($slug, 0, self::MAX_LENGTH), '-');
        if ($slug === '') {
            throw new InvalidArgumentException('The title cannot produce a valid material slug.');
        }

        return $slug;
    }

    public function validate(mixed $slug): string
    {
        if (
            !is_string($slug)
            || strlen($slug) > self::MAX_LENGTH
            || preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $slug) !== 1
        ) {
            throw new InvalidArgumentException('The material slug is invalid.');
        }

        return $slug;
    }

    public function withSuffix(string $slug, int $suffix): string
    {
        $slug = $this->validate($slug);
        if ($suffix < 2) {
            throw new InvalidArgumentException('A material slug suffix must be at least 2.');
        }

        $ending = '-' . $suffix;
        $base = rtrim(substr($slug, 0, self::MAX_LENGTH - strlen($ending)), '-');
        if ($base === '') {
            throw new InvalidArgumentException('The material slug is too short for this suffix.');
        }

        return $base . $ending;
    }
}
