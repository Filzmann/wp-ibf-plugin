/* Gutenberg-Block flz-ibf/anmeldung: dynamische Vorschau via ServerSideRender,
   ID der Fortbildung in der Seitenleiste einstellbar. Kein Build-Schritt. */
(function (wp) {
  'use strict';

  var el = wp.element.createElement;
  var registerBlockType = wp.blocks.registerBlockType;
  var ServerSideRender = wp.serverSideRender;
  var InspectorControls = wp.blockEditor ? wp.blockEditor.InspectorControls : wp.editor.InspectorControls;
  var PanelBody = wp.components.PanelBody;
  var TextControl = wp.components.TextControl;
  var __ = wp.i18n.__;

  registerBlockType('flz-ibf/anmeldung', {
    title: __('IBF-Anmeldung', 'flz_ibf_anmeldung'),
    description: __('Anmeldeformular für eine Fortbildung; ohne ID Übersicht aller sichtbaren Fortbildungen (jeweils mit Anmeldung bis Anmeldeschluss).', 'flz_ibf_anmeldung'),
    icon: 'forms',
    category: 'widgets',
    attributes: {
      fortbildungId: { type: 'number', default: 0 }
    },
    edit: function (props) {
      var attrs = props.attributes;
      return el(
        wp.element.Fragment,
        null,
        el(
          InspectorControls,
          null,
          el(
            PanelBody,
            { title: __('Einstellungen', 'flz_ibf_anmeldung') },
            el(TextControl, {
              label: __('Fortbildung-ID (0 = aktuelle Seite bzw. Übersicht aller Fortbildungen)', 'flz_ibf_anmeldung'),
              type: 'number',
              value: attrs.fortbildungId,
              onChange: function (value) {
                props.setAttributes({ fortbildungId: parseInt(value, 10) || 0 });
              }
            })
          )
        ),
        el(ServerSideRender, { block: 'flz-ibf/anmeldung', attributes: attrs })
      );
    },
    save: function () {
      return null; // dynamisch gerendert
    }
  });
})(window.wp);
