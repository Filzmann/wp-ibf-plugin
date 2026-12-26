<?php

namespace {

	class FlzibfSyncSigningTest extends \PHPUnit\Framework\TestCase {

		private const SECRET = 'test-secret';
		private const NOW = 1000000;

		public function testSignFormat() {
			$sig = \Flzibf_Sync_Signing::sign( self::SECRET, self::NOW, 'body' );
			$this->assertStringStartsWith( 'sha256=', $sig );
			$this->assertSame( $sig, \Flzibf_Sync_Signing::sign( self::SECRET, self::NOW, 'body' ) );
			$this->assertNotSame( $sig, \Flzibf_Sync_Signing::sign( 'anderes', self::NOW, 'body' ) );
			$this->assertNotSame( $sig, \Flzibf_Sync_Signing::sign( self::SECRET, self::NOW, 'anderer-body' ) );
		}

		public function testVerifyAllow() {
			$sig = \Flzibf_Sync_Signing::sign( self::SECRET, self::NOW, '{"a":1}' );
			$this->assertTrue( \Flzibf_Sync_Signing::verify( self::SECRET, (string) self::NOW, $sig, '{"a":1}', self::NOW ) );
		}

		public function testVerifyDeny() {
			$body = '{"a":1}';
			$sig = \Flzibf_Sync_Signing::sign( self::SECRET, self::NOW, $body );

			// leeres Secret
			$this->assertFalse( \Flzibf_Sync_Signing::verify( '', (string) self::NOW, $sig, $body, self::NOW ) );
			// manipulierter Body
			$this->assertFalse( \Flzibf_Sync_Signing::verify( self::SECRET, (string) self::NOW, $sig, '{"a":2}', self::NOW ) );
			// falsche Signatur
			$this->assertFalse( \Flzibf_Sync_Signing::verify( self::SECRET, (string) self::NOW, 'sha256=' . str_repeat( '0', 64 ), $body, self::NOW ) );
			// falsches Secret
			$this->assertFalse( \Flzibf_Sync_Signing::verify( 'falsch', (string) self::NOW, $sig, $body, self::NOW ) );
			// Timestamp außerhalb des Replay-Fensters (älter als 300s)
			$this->assertFalse( \Flzibf_Sync_Signing::verify( self::SECRET, (string) ( self::NOW - 301 ), $sig, $body, self::NOW ) );
			// Timestamp in der Zukunft außerhalb des Fensters
			$this->assertFalse( \Flzibf_Sync_Signing::verify( self::SECRET, (string) ( self::NOW + 301 ), $sig, $body, self::NOW ) );
			// unsauberes Timestamp-Format
			$this->assertFalse( \Flzibf_Sync_Signing::verify( self::SECRET, 'abc', $sig, $body, self::NOW ) );
			$this->assertFalse( \Flzibf_Sync_Signing::verify( self::SECRET, '1;DROP', $sig, $body, self::NOW ) );
		}

		public function testVerifyUsesSignatureOfGivenTimestamp() {
			// Signatur gilt nur exakt für ihren Timestamp (kein Replay mit anderem ts).
			$sig_now = \Flzibf_Sync_Signing::sign( self::SECRET, self::NOW, 'b' );
			$other_ts = self::NOW + 100;
			$this->assertFalse( \Flzibf_Sync_Signing::verify( self::SECRET, (string) $other_ts, $sig_now, 'b', self::NOW ) );
			$sig_other = \Flzibf_Sync_Signing::sign( self::SECRET, $other_ts, 'b' );
			$this->assertTrue( \Flzibf_Sync_Signing::verify( self::SECRET, (string) $other_ts, $sig_other, 'b', self::NOW ) );
		}
	}
}
