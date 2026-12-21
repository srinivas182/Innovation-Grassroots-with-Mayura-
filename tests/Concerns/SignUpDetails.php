<?php

namespace Tests\Concerns;

/** S25 Part B The "where you are" answers every sign-up now gives, for tests that post the sign-up form. */
trait SignUpDetails
{
    /** @return array<string, string> */
    protected static function aboutYou(): array
    {
        return ['gender' => 'prefer_not', 'province' => 'gauteng', 'municipality_code' => 'JHB', 'suburb' => 'Orlando West', 'street' => '12 Vilakazi Street', 'postal_code' => '1804'];
    }
}
