<?php

namespace flzlib_db_objects;

defined( 'ABSPATH' ) || exit;

/**
 * Gemeinsame Basisklasse für einfache Name/Wert-Einstellungen (Settings-Tabelle).
 *
 * Fachplugins mit einer Key-Value-Settings-Tabelle (name/value) erben davon
 * Konstruktor, Abruf nach Name und Persistenz-Mapping.
 */
abstract class FlzlibKeyValueSetting extends FlzlibDbObject {

	public string $name;
	public string $value;

	public function __construct( array $data ) {
		parent::__construct( $data['id'] ?? null );
		$this->name  = $data['name'];
		$this->value = $data['value'];
	}

	public static function get_value_by_name( string $name ): string {
		$setting = static::get_by_fields( array( 'name' => sanitize_text_field( $name ) ) );

		return $setting === null ? '' : (string) $setting->value;
	}

	protected function prepareDataForSaving(): array {
		return array(
			'name'  => $this->name,
			'value' => $this->value,
		);
	}
}
