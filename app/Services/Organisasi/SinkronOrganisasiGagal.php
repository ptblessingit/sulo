<?php

namespace App\Services\Organisasi;

use RuntimeException;

class SinkronOrganisasiGagal extends RuntimeException
{
    /** @param list<string> $galat */
    public function __construct(public readonly array $galat, public readonly bool $perluKonfirmasi = false)
    {
        parent::__construct(implode("\n", $galat));
    }
}
