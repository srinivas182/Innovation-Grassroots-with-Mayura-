<?php

namespace Tests\Feature\Platform;

use App\Modules\Platform\Mail\SkipReservedAddresses;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Demo and test addresses are never emailed, so they cannot bounce and hurt the sender reputation (Brevo). */
class SkipReservedAddressesTest extends TestCase
{
    public function test_reserved_addresses_are_dropped_and_real_ones_still_get_the_email(): void
    {
        foreach (['kamo@demo.grassroots.test', 'a@example.com', 'b@mail.example.org', 'c@x.invalid', 'd@site.example', 'nodomain'] as $address) {
            $this->assertTrue(SkipReservedAddresses::reserved($address), $address);
        }
        foreach (['srini@rightally.io', 'thandi@gmail.com', 'x@examples.co.za', 'y@test.co.za'] as $address) {
            $this->assertFalse(SkipReservedAddresses::reserved($address), $address);
        }

        config(['mail.default' => 'array']);
        Mail::raw('Hello', fn ($m) => $m->to('kamo@demo.grassroots.test')->subject('Only a demo account'));
        Mail::raw('Hello', fn ($m) => $m->to(['kamo@demo.grassroots.test', 'thandi@gmail.com'])->subject('Mixed'));
        $sent = collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage());

        $this->assertCount(1, $sent);
        $this->assertSame('Mixed', $sent[0]->getSubject());
        $this->assertSame(['thandi@gmail.com'], array_map(fn ($a) => $a->getAddress(), $sent[0]->getTo()));
    }
}
