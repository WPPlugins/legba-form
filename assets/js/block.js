/* Legba Form – "Legba Form" block (no build step). */
(function (wp) {
	'use strict';

	var el = wp.element.createElement;
	var be = wp.blockEditor;
	var c = wp.components;
	var SSR = wp.serverSideRender;
	var data = window.lgfBlock || { forms: [], i18n: {} };
	var t = data.i18n || {};
	var icon = el('svg', { viewBox: '0 0 24 24', width: 24, height: 24 },
		el('rect', { x: 4, y: 3, width: 16, height: 18, rx: 3, fill: 'none', stroke: '#4f46e5', strokeWidth: 1.8 }),
		el('rect', { x: 7, y: 7, width: 10, height: 2.2, rx: 1.1, fill: '#4f46e5' }),
		el('rect', { x: 7, y: 11, width: 10, height: 2.2, rx: 1.1, fill: '#9333ea' }),
		el('rect', { x: 7, y: 15, width: 6, height: 2.2, rx: 1.1, fill: '#4f46e5' })
	);

	wp.blocks.registerBlockType('legba-form/form', {
		apiVersion: 2,
		title: t.title || 'Legba Form',
		icon: icon,
		category: 'widgets',
		keywords: ['form', 'formulaire', 'contact', 'survey', 'sondage'],
		supports: { html: false },
		edit: function (props) {
			var a = props.attributes;
			var options = [{ value: 0, label: t.choose }].concat(data.forms);
			var picker = el(c.SelectControl, {
				label: t.choose, value: a.id, options: options,
				onChange: function (v) { props.setAttributes({ id: parseInt(v, 10) || 0 }); }
			});
			var inspector = el(be.InspectorControls, null,
				el(c.PanelBody, { title: t.settings, initialOpen: true },
					picker,
					el(c.SelectControl, {
						label: t.showTitle, value: a.title,
						options: [{ value: '', label: t['default'] }, { value: 'yes', label: t.yes }, { value: 'no', label: t.no }],
						onChange: function (v) { props.setAttributes({ title: v }); }
					}),
					a.id ? el(c.ExternalLink, { href: data.editUrl + a.id }, t.edit) : null
				)
			);
			if (!a.id) {
				return el('div', be.useBlockProps(), inspector,
					el(c.Placeholder, { icon: icon, label: t.title, instructions: data.forms.length ? t.choose : t.none },
						data.forms.length ? picker : el(c.Button, { variant: 'primary', href: data.newUrl, target: '_blank' }, t.create)
					)
				);
			}
			return el('div', be.useBlockProps(), inspector,
				el(c.Disabled, null, el(SSR, { block: 'legba-form/form', attributes: a }))
			);
		},
		save: function () { return null; }
	});
}(window.wp));
