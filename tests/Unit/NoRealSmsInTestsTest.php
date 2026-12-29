<?php

namespace Tests\Unit;

use Tests\TestCase;

class NoRealSmsInTestsTest extends TestCase
{
    /** The local .env sends through Telnyx; the tests must never text (and pay for) real phones. */
    public function test_tests_use_the_log_sms_driver(): void
    {
        $this->assertSame('log', config('services.sms.driver'));
        $this->assertEmpty(config('services.telnyx.key'));
    }
}
