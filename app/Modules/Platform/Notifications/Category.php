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
            // S17.2 Push to the app is on by default; it only reaches people who installed the app and allowed it.
            self::Safeguarding => ['email', 'whatsapp', 'push'],
            self::Messages => ['push'],
            default => ['email', 'push'],
        };
    }
}
