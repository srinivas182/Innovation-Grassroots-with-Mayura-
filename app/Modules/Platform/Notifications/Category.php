<?php

namespace App\Modules\Platform\Notifications;

enum Category: string
{
    case Applications = 'applications';
    case Mentoring = 'mentoring';
    case Messages = 'messages';
    case Ventures = 'ventures';
    case Funding = 'funding';
    case Account = 'account';
    case Safeguarding = 'safeguarding';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Default external channels (in-app is always on). WhatsApp is reserved for urgent alerts by default.
     *
     * @return list<string>
     */
    public function defaultChannels(): array
    {
        return match ($this) {
            self::Safeguarding => ['email', 'whatsapp'],
            self::Messages => [],
            default => ['email'],
        };
    }
}
