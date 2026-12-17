<?php
/**
 * Backend-Demoseite für die gemeinsamen UI-Komponenten.
 */

defined('ABSPATH') || exit;

/**
 * Registriert die Komponenten-Demo im Backend.
 */
function flzlib_ui_components_register_admin_demo_page(): void
{
    add_menu_page(
        'FLZ UI Components',
        'FLZ UI Components',
        'manage_options',
        'flz-ui-components',
        'flzlib_ui_components_render_admin_demo_page',
        'dashicons-layout',
        29
    );
}

/**
 * Rendert die Backend-Demoseite.
 */
function flzlib_ui_components_render_admin_demo_page(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Du hast keine Berechtigung, diese Seite aufzurufen.', 'flz-ibf-anmeldung'));
    }

    $renderer = flzlib_ui();
    $schema = flzlib_ui_components_demo_schema();
    $result = null;
    $values = flzlib_ui_components_demo_defaults();
    $submitted = isset($_POST['flzlib_ui_components_demo_submit']);

    if ($submitted) {
        check_admin_referer('flzlib_ui_components_demo');

        $posted_values = wp_unslash($_POST); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Die zentrale Demo-Validierung bereinigt feldbezogen anhand des Schemas.
        $result = flzlib_ui_validate($posted_values, $schema);
        $values = array_merge($values, $result->values());
    }

    echo '<div class="wrap flz-ui-demo">';
    echo wp_kses('<h1>' . esc_html__('FLZ UI Components', 'flz-ibf-anmeldung') . '</h1>', flzlib_ui_components_kses_allowed_html());
    echo wp_kses('<p class="flz-ui-demo__intro">' . esc_html__('Gemeinsame, zentral änderbare UI-Bausteine für WordPress-Plugins. Die Seite dient als lebende Referenz für Templates und Scripts.', 'flz-ibf-anmeldung') . '</p>', flzlib_ui_components_kses_allowed_html());

    if ($submitted && $result instanceof Flzlib_Ui_Components_Validation_Result) {
        if ($result->is_valid()) {
            echo wp_kses($renderer->notice('Die Demo-Eingabe ist gültig. Bereinigte Werte stehen jetzt serverseitig bereit.', 'success'), flzlib_ui_components_kses_allowed_html());
        } else {
            echo wp_kses($renderer->notice($result->first_error(), 'error'), flzlib_ui_components_kses_allowed_html());
        }
    }

    flzlib_ui_components_demo_render_buttons($renderer);
    flzlib_ui_components_demo_render_notices($renderer);
    flzlib_ui_components_demo_render_composed_components($renderer);
    flzlib_ui_components_demo_render_editable_rows($renderer);
    flzlib_ui_components_demo_render_form($renderer, $values, $result);
    flzlib_ui_components_demo_render_script_reference();

    echo '</div>';
}

/**
 * Gibt Beispielwerte für die Demo zurück.
 *
 * @return array<string,mixed>
 */
function flzlib_ui_components_demo_defaults(): array
{
    return array(
        'demo_text'     => 'AG Schach',
        'demo_email'    => 'demo-ui@example.test',
        'demo_password' => '',
        'demo_date'     => gmdate('Y-m-d'),
        'demo_time'     => '14:30',
        'demo_datetime' => gmdate('Y-m-d') . 'T14:30',
        'demo_number'   => '12',
        'demo_integer'  => '7',
        'demo_url'      => 'https://example.test/',
        'demo_tel'      => '+49 30 123456',
        'demo_textarea' => 'Kurzer Beschreibungstext für ein Formularfeld.',
        'demo_select'   => 'secondary',
        'demo_radio'    => 'weekly',
        'demo_checkbox' => '',
    );
}

/**
 * Gibt das Validierungsschema der Demo zurück.
 *
 * @return array<string,array>
 */
function flzlib_ui_components_demo_schema(): array
{
    return array(
        'demo_text'     => array(
            'type'       => 'text',
            'label'      => 'Textfeld',
            'required'   => true,
            'min_length' => 3,
            'max_length' => 80,
        ),
        'demo_email'    => array(
            'type'     => 'email',
            'label'    => 'E-Mail',
            'required' => true,
        ),
        'demo_password' => array(
            'type'       => 'password',
            'label'      => 'Passwort',
            'required'   => true,
            'min_length' => 8,
        ),
        'demo_date'     => array(
            'type'     => 'date',
            'label'    => 'Datum',
            'required' => true,
        ),
        'demo_time'     => array(
            'type'     => 'time',
            'label'    => 'Uhrzeit',
            'required' => true,
        ),
        'demo_datetime' => array(
            'type'     => 'datetime-local',
            'label'    => 'Datum mit Uhrzeit',
            'required' => true,
        ),
        'demo_number'   => array(
            'type'     => 'number',
            'label'    => 'Zahl',
            'required' => true,
            'min'      => 1,
            'max'      => 99,
        ),
        'demo_integer'  => array(
            'type'     => 'integer',
            'label'    => 'Ganze Zahl',
            'required' => true,
            'min'      => 1,
            'max'      => 13,
        ),
        'demo_url'      => array(
            'type'  => 'url',
            'label' => 'URL',
        ),
        'demo_tel'      => array(
            'type'  => 'tel',
            'label' => 'Telefon',
        ),
        'demo_textarea' => array(
            'type'       => 'textarea',
            'label'      => 'Mehrzeiliger Text',
            'max_length' => 500,
        ),
        'demo_select'   => array(
            'type'     => 'select',
            'label'    => 'Auswahl',
            'required' => true,
            'options'  => array(
                'primary'   => 'Primär',
                'secondary' => 'Sekundär',
                'danger'    => 'Warnend',
            ),
        ),
        'demo_radio'    => array(
            'type'     => 'radio',
            'label'    => 'Rhythmus',
            'required' => true,
            'options'  => array(
                'weekly' => 'Wöchentlich',
                'single' => 'Einzeltermin',
            ),
        ),
        'demo_checkbox' => array(
            'type'     => 'checkbox',
            'label'    => 'Einwilligung',
            'required' => true,
        ),
    );
}

/**
 * Rendert die Button-Demo.
 */
function flzlib_ui_components_demo_render_buttons(Flzlib_Ui_Components_Renderer $renderer): void
{
    echo '<section class="flz-ui-demo__section">';
    echo wp_kses('<h2>' . esc_html__('Buttons und Icon-Buttons', 'flz-ibf-anmeldung') . '</h2>', flzlib_ui_components_kses_allowed_html());
    echo wp_kses('<p>' . esc_html__('Icon-Buttons sind standardmäßig icon-only. Der funktionale Alt-Text beschreibt die Aktion; der Titel wird nur beim Hover sichtbar.', 'flz-ibf-anmeldung') . '</p>', flzlib_ui_components_kses_allowed_html());
    echo '<div class="flz-ui-demo__row">';
    echo wp_kses($renderer->button_new(array('label' => 'Neu anlegen')), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->button_save(array('label' => 'Speichern')), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->button_delete(array('label' => 'Eintrag löschen', 'type' => 'button')), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->button_edit(array('label' => 'Eintrag bearbeiten')), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->button_filter(array('label' => 'Liste filtern')), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->button_upload(array('label' => 'CSV importieren')), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->button_export(array('label' => 'CSV exportieren')), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->button_reset(array('label' => 'Liste zurücksetzen')), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->button(array('label' => 'Sekundär', 'variant' => 'secondary')), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->icon_button(array('icon' => 'check', 'icon_alt' => 'Aktion bestätigen', 'variant' => 'primary')), flzlib_ui_components_kses_allowed_html());
    echo '</div>';
    echo '</section>';
}

/**
 * Rendert die Notice-Demo.
 */
function flzlib_ui_components_demo_render_notices(Flzlib_Ui_Components_Renderer $renderer): void
{
    echo '<section class="flz-ui-demo__section">';
    echo wp_kses('<h2>' . esc_html__('Notices', 'flz-ibf-anmeldung') . '</h2>', flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->notice('Info-Hinweis: ruhig, sichtbar, ohne Alarmismus.', 'info'), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->notice('Erfolg: Die Aktion wurde verarbeitet.', 'success'), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->notice('Fehler: Diese Meldung kann direkt aus der Validierung kommen.', 'error'), flzlib_ui_components_kses_allowed_html());
    echo '</section>';
}

/**
 * Rendert zusammengesetzte Layout-Komponenten.
 */
function flzlib_ui_components_demo_render_composed_components(Flzlib_Ui_Components_Renderer $renderer): void
{
    echo '<section class="flz-ui-demo__section">';
    echo wp_kses('<h2>' . esc_html__('Verbundkomponenten', 'flz-ibf-anmeldung') . '</h2>', flzlib_ui_components_kses_allowed_html());
    echo wp_kses('<p>' . esc_html__('CSV-Panel, Aktionsformular, Floating-Panel, Feld-Matrix und Karten setzen sich aus den bestehenden Feldern und Buttons zusammen.', 'flz-ibf-anmeldung') . '</p>', flzlib_ui_components_kses_allowed_html());

    echo '<div class="flz-ui-demo__row">';
    echo wp_kses($renderer->action_form_button(
        array(
            'preset' => 'reset',
            'label'  => 'Demo-Daten zurücksetzen',
            'method' => 'post',
            'nonce'  => 'flzlib_ui_components_demo',
            'hidden' => array('demo_action' => 'reset'),
        )
    ), flzlib_ui_components_kses_allowed_html());
    echo '</div>';

    echo wp_kses($renderer->floating_action_panel(
        array(
            'id'           => 'flz-ui-demo-floating-panel',
            'title'        => 'Floating-Panel',
            'description'  => 'Demo für lange Frontend-Seiten: Der Button bleibt erreichbar und öffnet ein ruhiges Panel.',
            'button_label' => 'Demo-Panel öffnen',
            'content'      => '<p>' . esc_html__('Hier könnte ein Formular stehen. Auf Mobilgeräten wird daraus ein Bottom-Sheet.', 'flz-ibf-anmeldung') . '</p>',
        )
    ), flzlib_ui_components_kses_allowed_html());

    echo wp_kses($renderer->csv_panel(
        array(
            'title'       => 'CSV-Import/-Export',
            'description' => 'Einheitlicher Block für Listen, bei denen CSV-Daten heruntergeladen oder importiert werden.',
            'format'      => 'Titel; Datum; Status',
            'export'      => array(
                'href'  => '#',
                'label' => 'Demo-CSV herunterladen',
            ),
            'upload'      => array(
                'file_name'    => 'demo-csv',
                'file_label'   => 'Demo-CSV-Datei',
                'button_label' => 'Demo-CSV importieren',
                'nonce'        => 'flzlib_ui_components_demo',
                'hidden'       => array('demo_action' => 'csv_upload'),
            ),
        )
    ), flzlib_ui_components_kses_allowed_html());

    echo wp_kses('<h3>' . esc_html__('Field Matrix', 'flz-ibf-anmeldung') . '</h3>', flzlib_ui_components_kses_allowed_html());
    echo wp_kses('<p>' . esc_html__('Die Matrix rendert eine erste Zeile und ergänzt per Plus-Button weitere leere Zeilen.', 'flz-ibf-anmeldung') . '</p>', flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->field_matrix(
        array(
            'id'        => 'flz-ui-demo-matrix',
            'rows'      => array(
                array('active' => true, 'weekday' => '3', 'start' => '14:30', 'room' => 'Aula'),
            ),
            'min_rows'  => 1,
            'add_label' => 'Weitere Zeile hinzufügen',
            'columns'   => array(
                array('label' => 'Aktiv', 'field' => array('type' => 'checkbox', 'name' => 'demo_matrix[{index}][active]', 'label' => 'aktiv', 'checked_key' => 'active')),
                array('label' => 'Wochentag', 'field' => array('type' => 'select', 'name' => 'demo_matrix[{index}][weekday]', 'value_key' => 'weekday', 'options' => array('1' => 'Montag', '2' => 'Dienstag', '3' => 'Mittwoch'), 'aria_label' => 'Wochentag')),
                array('label' => 'Beginn', 'field' => array('type' => 'time', 'name' => 'demo_matrix[{index}][start]', 'value_key' => 'start', 'aria_label' => 'Beginn')),
                array('label' => 'Raum', 'field' => array('type' => 'text', 'name' => 'demo_matrix[{index}][room]', 'value_key' => 'room', 'aria_label' => 'Raum')),
            ),
        )
    ), flzlib_ui_components_kses_allowed_html());

    echo wp_kses('<h3>' . esc_html__('Cards', 'flz-ibf-anmeldung') . '</h3>', flzlib_ui_components_kses_allowed_html());
    echo wp_kses('<p>' . esc_html__('Die Karten orientieren sich an den ruhigen News-Kacheln der Website: Bild, Titel, Kurztext, Metadaten und klare Aktionen.', 'flz-ibf-anmeldung') . '</p>', flzlib_ui_components_kses_allowed_html());
    echo '<div class="flz-ui-card-grid">';
    echo wp_kses($renderer->card(
        array(
            'image_url' => esc_url(FLZLIB_UI_COMPONENTS_URL . 'assets/img/demo-card-news.svg'),
            'image_alt' => 'Abstrakte Vorschaugrafik für eine AG-Karte',
            'title'     => 'Basketball AG',
            'text'      => 'Spaß am Basketballspiel für Neulinge und Fortgeschrittene.',
            'meta'      => array(
                'Zeit'   => 'Do, 13:40–15:10',
                'Plätze' => '8 frei von 20',
            ),
            'actions'   => array(
                array('href' => '#', 'label' => 'Details anzeigen', 'variant' => 'secondary', 'icon' => 'view', 'icon_alt' => 'Details anzeigen'),
            ),
        )
    ), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->choice_card(
        array(
            'name'      => 'demo_card_choice',
            'value'     => 'instrumental',
            'checked'   => true,
            'image_url' => esc_url(FLZLIB_UI_COMPONENTS_URL . 'assets/img/demo-card-choice.svg'),
            'image_alt' => 'Abstrakte Vorschaugrafik für eine auswählbare Karte',
            'title'     => 'Instrumental AG auswählen',
            'kicker'    => 'Auswahlkarte',
            'meta'      => array(
                'Zeit'   => 'Mi, 13:40–14:40',
                'Plätze' => '12 frei von 20',
            ),
        )
    ), flzlib_ui_components_kses_allowed_html());
    echo '</div>';
    echo '</section>';
}

/**
 * Rendert die Demo für bearbeitbare Tabellenzeilen.
 */
function flzlib_ui_components_demo_render_editable_rows(Flzlib_Ui_Components_Renderer $renderer): void
{
    $demo_new_row = $renderer->editable_row(
        array(
            'id'         => 'flz-ui-demo-editable-new',
            'new'        => true,
            'row_hidden' => true,
            'form'       => array(
                'method' => 'post',
                'nonce'  => 'flzlib_ui_components_demo',
                'hidden' => array('demo_row[id]' => ''),
            ),
            'cells'      => array(
                array(
                    'view'  => '',
                    'field' => array('type' => 'text', 'name' => 'demo_row[title]', 'label' => 'Titel', 'required' => true),
                ),
                array(
                    'view'  => '',
                    'field' => array('type' => 'date', 'name' => 'demo_row[date]', 'label' => 'Datum', 'required' => true),
                ),
                array(
                    'view'  => 'neu',
                    'field' => array('type' => 'select', 'name' => 'demo_row[status]', 'label' => 'Status', 'value' => 'draft', 'options' => array('draft' => 'Entwurf', 'active' => 'Aktiv')),
                ),
            ),
            'save'       => array('label' => 'Demo-Zeile speichern', 'type' => 'button'),
        )
    );
    $demo_existing_row = $renderer->editable_row(
        array(
            'id'    => 'flz-ui-demo-editable-1',
            'form'  => array(
                'method' => 'post',
                'nonce'  => 'flzlib_ui_components_demo',
                'hidden' => array('demo_row[id]' => '1'),
            ),
            'cells' => array(
                array(
                    'view'  => 'AG Schach',
                    'field' => array('type' => 'text', 'name' => 'demo_row[title]', 'label' => 'Titel', 'value' => 'AG Schach', 'required' => true),
                ),
                array(
                    'view'  => flzlib_ui_format_date(time()),
                    'field' => array('type' => 'date', 'name' => 'demo_row[date]', 'label' => 'Datum', 'value' => gmdate('Y-m-d'), 'required' => true),
                ),
                array(
                    'view'  => 'Aktiv',
                    'field' => array('type' => 'select', 'name' => 'demo_row[status]', 'label' => 'Status', 'value' => 'active', 'options' => array('draft' => 'Entwurf', 'active' => 'Aktiv')),
                ),
            ),
            'details' => array(
                'label'  => 'Zusatzdaten',
                'fields' => array(
                    array('type' => 'email', 'name' => 'demo_row[email]', 'label' => 'Kontakt', 'value' => 'demo-ui@example.test'),
                    array('type' => 'textarea', 'name' => 'demo_row[note]', 'label' => 'Notiz', 'value' => 'Detailfelder brauchen keine eigene Seitenleiste.'),
                ),
            ),
            'save'  => array('label' => 'Demo-Zeile speichern', 'type' => 'button'),
            'extra_actions' => $renderer->button_delete(array('label' => 'Demo-Zeile löschen', 'type' => 'button')),
        )
    );

    echo '<section class="flz-ui-demo__section">';
    echo wp_kses('<h2>' . esc_html__('Editable Rows', 'flz-ibf-anmeldung') . '</h2>', flzlib_ui_components_kses_allowed_html());
    echo wp_kses('<p>' . esc_html__('Der Edit-Button macht Tabellenzellen direkt bearbeitbar. Zusätzliche Detailfelder können in einer zweiten Zeile erscheinen; der Neu-Button blendet eine leere Einfügezeile ein.', 'flz-ibf-anmeldung') . '</p>', flzlib_ui_components_kses_allowed_html());
    echo '<p>';
    echo wp_kses($renderer->button_new(array('label' => 'Neue Demo-Zeile anlegen', 'attrs' => array('data-flz-ui-show-new-row' => 'flz-ui-demo-editable-new'))), flzlib_ui_components_kses_allowed_html());
    echo '</p>';
    echo '<table class="widefat striped">';
    echo wp_kses('<thead><tr><th>' . esc_html__('Titel', 'flz-ibf-anmeldung') . '</th><th>' . esc_html__('Datum', 'flz-ibf-anmeldung') . '</th><th>' . esc_html__('Status', 'flz-ibf-anmeldung') . '</th><th>' . esc_html__('Aktionen', 'flz-ibf-anmeldung') . '</th></tr></thead>', flzlib_ui_components_kses_allowed_html());
    echo '<tbody>';
    echo wp_kses($demo_new_row, flzlib_ui_components_kses_allowed_html());
    echo wp_kses($demo_existing_row, flzlib_ui_components_kses_allowed_html());
    echo '</tbody>';
    echo '</table>';
    echo '</section>';
}

/**
 * Rendert die Formular-Demo.
 *
 * @param array<string,mixed> $values Formularwerte.
 */
function flzlib_ui_components_demo_render_form(Flzlib_Ui_Components_Renderer $renderer, array $values, ?Flzlib_Ui_Components_Validation_Result $result): void
{
    $action_url = esc_url(menu_page_url('flz-ui-components', false));

    echo '<section class="flz-ui-demo__section">';
    echo wp_kses('<h2>' . esc_html__('Formularfelder und Validierung', 'flz-ibf-anmeldung') . '</h2>', flzlib_ui_components_kses_allowed_html());
    echo wp_kses('<p>' . esc_html__('Die Demo validiert serverseitig. Einfach ein Pflichtfeld leeren oder eine falsche E-Mail testen. Sichtbare Datumswerte werden im Projekt einheitlich als TT.MM.JJ ausgegeben.', 'flz-ibf-anmeldung') . '</p>', flzlib_ui_components_kses_allowed_html());
    echo wp_kses('<p><strong>' . esc_html__('Heute formatiert:', 'flz-ibf-anmeldung') . '</strong> ' . esc_html(flzlib_ui_format_date(time())) . '</p>', flzlib_ui_components_kses_allowed_html());

    $form_start = $renderer->form_start(
        array(
            'action' => $action_url,
            'method' => 'post',
            'nonce'  => 'flzlib_ui_components_demo',
            'class'  => 'flz-ui-demo__form',
            'hidden' => array(
                'flzlib_ui_components_demo_submit' => '1',
            ),
        )
    );
    echo wp_kses($form_start, flzlib_ui_components_kses_allowed_html());

    echo '<div class="flz-ui-demo__grid">';

    echo wp_kses($renderer->input('text', array('name' => 'demo_text', 'label' => 'Text', 'value' => $values['demo_text'], 'required' => true, 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->input('email', array('name' => 'demo_email', 'label' => 'E-Mail', 'value' => $values['demo_email'], 'required' => true, 'autocomplete' => 'email', 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->input('password', array('name' => 'demo_password', 'label' => 'Passwort', 'value' => $values['demo_password'], 'required' => true, 'minlength' => 8, 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->input('date', array('name' => 'demo_date', 'label' => 'Datum', 'value' => $values['demo_date'], 'required' => true, 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->input('time', array('name' => 'demo_time', 'label' => 'Uhrzeit', 'value' => $values['demo_time'], 'required' => true, 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->input('datetime-local', array('name' => 'demo_datetime', 'label' => 'Datum mit Uhrzeit', 'value' => $values['demo_datetime'], 'required' => true, 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->input('number', array('name' => 'demo_number', 'label' => 'Zahl', 'value' => $values['demo_number'], 'required' => true, 'min' => 1, 'max' => 99, 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->input('integer', array('name' => 'demo_integer', 'label' => 'Ganze Zahl', 'value' => $values['demo_integer'], 'required' => true, 'min' => 1, 'max' => 13, 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->input('url', array('name' => 'demo_url', 'label' => 'URL', 'value' => $values['demo_url'], 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->input('tel', array('name' => 'demo_tel', 'label' => 'Telefon', 'value' => $values['demo_tel'], 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->field(array('type' => 'select', 'name' => 'demo_select', 'label' => 'Auswahl', 'value' => $values['demo_select'], 'required' => true, 'options' => array('primary' => 'Primär', 'secondary' => 'Sekundär', 'danger' => 'Warnend'), 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->field(array('type' => 'radio', 'name' => 'demo_radio', 'label' => 'Radio-Gruppe', 'value' => $values['demo_radio'], 'required' => true, 'options' => array('weekly' => 'Wöchentlich', 'single' => 'Einzeltermin'), 'errors' => $result)), flzlib_ui_components_kses_allowed_html());

    echo '</div>';

    echo wp_kses($renderer->field(array('type' => 'textarea', 'name' => 'demo_textarea', 'label' => 'Textarea', 'value' => $values['demo_textarea'], 'description' => 'Für längere Hinweise oder Beschreibungstexte.', 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo wp_kses($renderer->field(array('type' => 'checkbox', 'name' => 'demo_checkbox', 'label' => 'Ich bestätige die Demo-Einwilligung.', 'checked' => !empty($values['demo_checkbox']), 'required' => true, 'errors' => $result)), flzlib_ui_components_kses_allowed_html());
    echo '<p class="flz-ui-demo__actions">';
    echo wp_kses($renderer->button_save(array('label' => 'Demo validieren')), flzlib_ui_components_kses_allowed_html());
    echo '</p>';
    echo wp_kses($renderer->form_end(), flzlib_ui_components_kses_allowed_html());
    echo '</section>';
}

/**
 * Rendert eine kurze JS-Referenz.
 */
function flzlib_ui_components_demo_render_script_reference(): void
{
    echo '<section class="flz-ui-demo__section">';
    echo wp_kses('<h2>' . esc_html__('Script-API', 'flz-ibf-anmeldung') . '</h2>', flzlib_ui_components_kses_allowed_html());
    echo wp_kses('<p>' . esc_html__('Auch in JavaScript müssen grafische Icons einen Alternativtext erhalten.', 'flz-ibf-anmeldung') . '</p>', flzlib_ui_components_kses_allowed_html());
    echo '<pre class="flz-ui-demo__code"><code>';
    echo esc_html(
        "const button = window.flzUi.createButton({\n"
        . "  icon: 'plus',\n"
        . "  altText: 'Neu anlegen',\n"
        . "  label: 'Neu',\n"
        . "  variant: 'primary'\n"
        . '});'
    );
    echo '</code></pre>';
    echo '</section>';
}
