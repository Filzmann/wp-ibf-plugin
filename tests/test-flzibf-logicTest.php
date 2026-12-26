<?php

namespace {

	class FlzibfLogicTest extends \PHPUnit\Framework\TestCase {

		public function testStatuses() {
			$s = \Flzibf_Logic::statuses();
			$this->assertContains( 'angemeldet', $s );
			$this->assertContains( 'bestaetigt', $s );
			$this->assertContains( 'warteliste', $s );
			$this->assertContains( 'krank', $s );
			$this->assertContains( 'abgemeldet', $s );
			$this->assertTrue( \Flzibf_Logic::is_valid_status( 'krank' ) );
			$this->assertFalse( \Flzibf_Logic::is_valid_status( 'egal' ) );
			$this->assertTrue( \Flzibf_Logic::is_active_status( 'angemeldet' ) );
			$this->assertFalse( \Flzibf_Logic::is_active_status( 'abgemeldet' ) );
		}

		public function testAnmeldungOffen() {
			$this->assertTrue( \Flzibf_Logic::is_anmeldung_offen( '2026-12-31', '2026-12-26' ) );
			$this->assertFalse( \Flzibf_Logic::is_anmeldung_offen( '2026-12-20', '2026-12-26' ) );
			$this->assertTrue( \Flzibf_Logic::is_anmeldung_offen( '2026-12-26', '2026-12-26' ) );
		}

		public function testKapazitaet() {
			$this->assertFalse( \Flzibf_Logic::is_kapazitaet_erreicht( 10, 5 ) );
			$this->assertTrue( \Flzibf_Logic::is_kapazitaet_erreicht( 10, 10 ) );
			$this->assertTrue( \Flzibf_Logic::is_kapazitaet_erreicht( 10, 11 ) );
			$this->assertTrue( \Flzibf_Logic::can_bestaetigen( 10, 5 ) );
			$this->assertFalse( \Flzibf_Logic::can_bestaetigen( 10, 10 ) );
		}

		public function testAufbewahrungAbgelaufen() {
			$this->assertTrue( \Flzibf_Logic::aufbewahrung_abgelaufen( '2025-01-01', 12, '2026-12-26' ) );
			$this->assertFalse( \Flzibf_Logic::aufbewahrung_abgelaufen( '2026-06-01', 12, '2026-12-26' ) );
		}

		public function testErinnerungFaellig() {
			// Ereignis heute oder in 1..n Tagen -> fällig; in der Vergangenheit oder weiter weg -> nicht.
			$this->assertTrue( \Flzibf_Logic::erinnerung_faellig( '2026-12-26', 7, '2026-12-26' ) );
			$this->assertTrue( \Flzibf_Logic::erinnerung_faellig( '2026-12-28', 7, '2026-12-26' ) );
			$this->assertFalse( \Flzibf_Logic::erinnerung_faellig( '2026-12-20', 7, '2026-12-26' ) );
			$this->assertFalse( \Flzibf_Logic::erinnerung_faellig( '2027-02-01', 7, '2026-12-26' ) );
		}

		public function testNormalizeDate() {
			$this->assertSame( '2026-12-26', \Flzibf_Logic::normalize_date( '2026-12-26' ) );
			$this->assertSame( '', \Flzibf_Logic::normalize_date( 'unsinn' ) );
			$this->assertSame( '', \Flzibf_Logic::normalize_date( '' ) );
		}

		public function testAnzeigeDatum() {
			$this->assertSame( '26.12.2026', \Flzibf_Logic::anzeige_datum( '2026-12-26' ) );
			// Ungültig wird durchgereicht (Dokumentenverhalten).
			$this->assertSame( 'unsinn', \Flzibf_Logic::anzeige_datum( 'unsinn' ) );
		}

		public function testEmail() {
			$this->assertSame( 'a@b.co', \Flzibf_Logic::normalize_email( '  A@B.co ' ) );
			$this->assertTrue( \Flzibf_Logic::is_valid_email( 'a@b.co' ) );
			$this->assertFalse( \Flzibf_Logic::is_valid_email( 'keine-mail' ) );
		}

		public function testSanitizeFeldDefs() {
			$defs = \Flzibf_Logic::sanitize_feld_defs( array(
				array( 'label' => '  TShirt ', 'type' => 'select', 'options' => "S\n M \nS" ),
				array( 'label' => '', 'type' => 'text' ),
				array( 'label' => 'x', 'type' => 'unbekannt' ),
			) );
			$this->assertCount( 2, $defs );
			$this->assertSame( 'tshirt', $defs[0]['key'] );
			$this->assertSame( 'TShirt', $defs[0]['label'] );
			$this->assertSame( array( 'S', 'M' ), $defs[0]['options'] );
			// unbekannter Typ fällt auf text zurück
			$this->assertSame( 'text', $defs[1]['type'] );
		}
	}
}
