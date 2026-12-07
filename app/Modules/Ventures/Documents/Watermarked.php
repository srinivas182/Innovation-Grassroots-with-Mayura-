<?php

namespace App\Modules\Ventures\Documents;

/** The bytes to send, the file name to send them under, and whether a visible mark was added. */
final readonly class Watermarked
{
    public function __construct(
        public string $contents,
        public string $fileName,
        public bool $marked,
    ) {}
}
