<?php

namespace {

	require_once dirname( __DIR__ ) . '/includes/class-flzibf-sync-client.php';
	require_once dirname( __DIR__ ) . '/includes/class-flzibf-sync-core.php';

	class FlzibfSyncCoreTest extends \PHPUnit\Framework\TestCase {

		public function setUp(): void {
			parent::setUp();
			$GLOBALS['test_options'] = array();
			Flzibf_Sync_Core::$suppress_dispatch = false;
		}

		public function tearDown(): void {
			$GLOBALS['test_options'] = array();
			Flzibf_Sync_Core::$suppress_dispatch = false;
			parent::tearDown();
		}

		public function test_retention_tage_default_und_clamp(): void {
			$this->assertSame( 30, Flzibf_Sync_Core::retention_tage() );

			$GLOBALS['test_options'][ Flzibf_Sync_Core::OPTION_RETENTION_TAGE ] = 999;
			$this->assertSame( 90, Flzibf_Sync_Core::retention_tage() );

			$GLOBALS['test_options'][ Flzibf_Sync_Core::OPTION_RETENTION_TAGE ] = 0;
			$this->assertSame( 1, Flzibf_Sync_Core::retention_tage() );

			$GLOBALS['test_options'][ Flzibf_Sync_Core::OPTION_RETENTION_TAGE ] = 14;
			$this->assertSame( 14, Flzibf_Sync_Core::retention_tage() );
		}

		public function test_formular_offen_ohne_kopplung(): void {
			// Ohne Koppelungsmodus (Option nicht gesetzt) ist das Formular immer offen.
			$this->assertTrue( Flzibf_Sync_Core::formular_offen() );
		}

		public function test_dispatch_ist_ohne_kopplung_ein_noop(): void {
			// Darf weder HTTP-Request auslösen noch eine Exception werfen.
			Flzibf_Sync_Core::dispatch( 'test.event', array( 'foo' => 'bar' ) );
			$this->assertTrue( true );
		}

}
}
