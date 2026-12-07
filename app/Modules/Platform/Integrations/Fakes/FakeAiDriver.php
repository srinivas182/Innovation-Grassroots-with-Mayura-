<?php

namespace App\Modules\Platform\Integrations\Fakes;

use App\Modules\Platform\Integrations\Contracts\AiDriver;

/** Test double: returns a predictable draft so flows can be built without an AI account. */
class FakeAiDriver implements AiDriver
{
    public function complete(string $system, string $input): string
    {
        return 'Draft: '.mb_substr(trim($input), 0, 200);
    }

    public function model(): string
    {
        return 'fake-model';
    }
}
