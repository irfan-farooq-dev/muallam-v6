<?php

namespace App\Enums\Course;

/**
 * A lecture material is an uploaded file (kept private) or a link to somewhere else (slides, a repository).
 */
enum MaterialKind: string
{
    case File = 'file';
    case Link = 'link';

    public function label(): string
    {
        return match ($this) {
            self::File => 'File',
            self::Link => 'Link',
        };
    }
}
