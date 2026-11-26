/* RM Local Reviews for Google – blok edytora (Gutenberg), bez kompilacji. */
(function (wp) {
	'use strict';
	if (!wp || !wp.blocks) return;
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor || wp.editor;
	var C = wp.components;
	var SSR = wp.serverSideRender;
	var cfg = window.RMGR_BLOCK || { layouts: {}, themes: {}, title: '', inherit: '' };

	var layoutOptions = Object.keys(cfg.layouts).map(function (k) { return { value: k, label: cfg.layouts[k] }; });
	var themes = cfg.themes && Object.keys(cfg.themes).length ? cfg.themes : { light: 'Jasny', dark: 'Ciemny' };
	var themeOptions = Object.keys(themes).map(function (k) { return { value: k, label: themes[k] }; });

	var icon = el('svg', { viewBox: '0 0 24 24', width: 24, height: 24, 'aria-hidden': true },
		el('path', { fill: '#e8a317', d: 'M12 2l2.9 6.3 6.9.7-5.2 4.6 1.5 6.8L12 17l-6.1 3.4 1.5-6.8L2.2 9l6.9-.7z' }));

	wp.blocks.registerBlockType('redmustang/google-reviews', {
		apiVersion: 2,
		title: __('Google Reviews', 'rm-local-reviews-for-google'),
		description: __('Google reviews with reviewer photos – RM Local Reviews for Google.', 'rm-local-reviews-for-google'),
		category: 'widgets',
		icon: icon,
		keywords: ['google', 'opinie', 'reviews'],
		supports: { html: false, align: ['wide', 'full'] },
		attributes: {
			layout: { type: 'string', default: '' },
			theme: { type: 'string', default: '' },
			limit: { type: 'number', default: 0 },
			minRating: { type: 'number', default: 0 },
			textOnly: { type: 'boolean', default: true },
			title: { type: 'string', default: '' },
			name: { type: 'string', default: '' },
			position: { type: 'string', default: 'left' },
			replies: { type: 'string', default: '' }
		},
		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = be.useBlockProps ? be.useBlockProps() : {};
			return el('div', blockProps,
				el(be.InspectorControls, null,
					el(C.PanelBody, { title: __('Settings', 'rm-local-reviews-for-google'), initialOpen: true },
						el(C.SelectControl, { label: __('Layout', 'rm-local-reviews-for-google'), value: a.layout, options: layoutOptions, onChange: function (v) { set({ layout: v }); } }),
						el(C.SelectControl, {
							label: __('Theme', 'rm-local-reviews-for-google'), value: a.theme,
							options: themeOptions,
							onChange: function (v) { set({ theme: v }); }
						}),
						a.layout !== 'badge' && el(C.RangeControl, { label: __('Number of reviews (0 = recommended for the layout)', 'rm-local-reviews-for-google'), value: a.limit, min: 0, max: 50, onChange: function (v) { set({ limit: v || 0 }); } }),
						a.layout !== 'badge' && el(C.SelectControl, {
							label: __('Minimum rating', 'rm-local-reviews-for-google'), value: String(a.minRating),
							options: [
								{ value: '0', label: __('As in plugin settings', 'rm-local-reviews-for-google') },
								{ value: '5', label: '5★' },
								{ value: '4', label: __('4★ and up', 'rm-local-reviews-for-google') },
								{ value: '3', label: __('3★ and up', 'rm-local-reviews-for-google') },
								{ value: '1', label: __('All', 'rm-local-reviews-for-google') }
							],
							onChange: function (v) { set({ minRating: parseInt(v, 10) || 0 }); }
						}),
						a.layout !== 'badge' && el(C.ToggleControl, { label: __('Only reviews with text', 'rm-local-reviews-for-google'), checked: !!a.textOnly, onChange: function (v) { set({ textOnly: !!v }); } }),
						a.layout !== 'badge' && el(C.SelectControl, {
							label: __('Owner replies', 'rm-local-reviews-for-google'), value: a.replies,
							options: [{ value: '', label: __('As in plugin settings', 'rm-local-reviews-for-google') }, { value: 'yes', label: __('Show', 'rm-local-reviews-for-google') }, { value: 'no', label: __('Hide', 'rm-local-reviews-for-google') }],
							onChange: function (v) { set({ replies: v }); }
						}),
						(a.layout === 'panel' || a.layout === 'quote' || a.layout === 'floating' || a.layout === '') && el(C.TextControl, { label: __('Heading', 'rm-local-reviews-for-google'), value: a.title, placeholder: cfg.title, onChange: function (v) { set({ title: v }); } }),
						(a.layout === 'floating' || a.layout === '') && el(C.SelectControl, {
							label: __('Badge position', 'rm-local-reviews-for-google'), value: a.position,
							options: [{ value: '', label: cfg.inherit || '—' }, { value: 'left', label: __('Bottom left corner', 'rm-local-reviews-for-google') }, { value: 'right', label: __('Bottom right corner', 'rm-local-reviews-for-google') }],
							onChange: function (v) { set({ position: v }); }
						}),
						el(C.TextControl, { label: __('Name below the rating', 'rm-local-reviews-for-google'), value: a.name, placeholder: __('As in plugin settings', 'rm-local-reviews-for-google'), onChange: function (v) { set({ name: v }); } })
					)
				),
				el(SSR, { block: 'redmustang/google-reviews', attributes: a })
			);
		},
		save: function () { return null; }
	});
})(window.wp);
