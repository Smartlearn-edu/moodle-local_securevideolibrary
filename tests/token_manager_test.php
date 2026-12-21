<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_securevideolibrary;

/**
 * Unit tests for token_manager.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_securevideolibrary\token_manager
 */
final class token_manager_test extends \advanced_testcase {
    /**
     * Test mobile stream token generation, verification, and tamper rejection.
     */
    public function test_mobile_stream_token_lifecycle(): void {
        $this->resetAfterTest();

        $token = token_manager::generate_mobile_stream_token(42, 100, 15, 3600);
        $this->assertNotEmpty($token);

        // Valid verification.
        $this->assertSame(42, token_manager::verify_mobile_stream_token($token, 100, 15));

        // Mismatched mediaid or cmid must fail.
        $this->assertSame(0, token_manager::verify_mobile_stream_token($token, 101, 15));
        $this->assertSame(0, token_manager::verify_mobile_stream_token($token, 100, 16));

        // Tampered signature must fail.
        $tampered = substr($token, 0, -1) . (substr($token, -1) === 'a' ? 'b' : 'a');
        $this->assertSame(0, token_manager::verify_mobile_stream_token($tampered, 100, 15));

        // Expired token must fail.
        $expired = token_manager::generate_mobile_stream_token(42, 100, 15, -10);
        $this->assertSame(0, token_manager::verify_mobile_stream_token($expired, 100, 15));
    }

    /**
     * Test ephemeral key token generation and single-use consumption.
     */
    public function test_key_token_single_use(): void {
        $this->resetAfterTest();

        $token = token_manager::generate_key_token(77);
        $this->assertSame(32, strlen($token));

        // Missing header token must fail in standard mode.
        $this->assertFalse(token_manager::verify_and_consume_token(77, $token, '', false));

        // Mismatched header token must fail.
        $this->assertFalse(token_manager::verify_and_consume_token(77, $token, str_repeat('0', 32), false));

        // Valid first consumption succeeds.
        $this->assertTrue(token_manager::verify_and_consume_token(77, $token, $token, false));

        // Replay must fail.
        $this->assertFalse(token_manager::verify_and_consume_token(77, $token, $token, false));
    }
}
