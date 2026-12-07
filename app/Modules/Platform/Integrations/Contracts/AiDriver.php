<?php

namespace App\Modules\Platform\Integrations\Contracts;

/** Raw access to a large language model. Use App\\Modules\\Platform\\Ai\\AiAssistant instead: it logs every call and keeps output as a draft. */
interface AiDriver
{
    /** Returns the model's text for a system instruction and user input. */
    public function complete(string $system, string $input): string;

    /** Name of the model used, for the audit trail. */
    public function model(): string;
}
