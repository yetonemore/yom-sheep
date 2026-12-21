(function (wp) {
	if (!wp || !wp.blocks || !wp.element || !wp.i18n || !wp.blockEditor || !wp.components) {
		return;
	}
	var el = wp.element.createElement;
	var ssrModule = wp.serverSideRender || {};
	var ServerSideRender = ssrModule.ServerSideRender || ssrModule.default || ssrModule;

	wp.blocks.registerBlockType('yom-sheep/catalog', {
		title: wp.i18n.__( 'Yet One More SheeP Catalog', 'yet-one-more-sheep' ),
		icon: 'filter',
		category: 'widgets',
		attributes: {
			datasetId: { type: 'integer', default: 0 },
			layoutOverride: { type: 'string', default: '' },
			fullBleed: { type: 'string', default: '' }
		},
		edit: function (props) {
			var attributes = props.attributes || {};
			return el(
				'div',
				{ className: 'yom-sheep-block-editor' },
				el(
					wp.blockEditor.InspectorControls,
					null,
					el(
						wp.components.PanelBody,
						{ title: wp.i18n.__( 'Yet One More SheeP', 'yet-one-more-sheep' ), initialOpen: true },
						el(wp.components.TextControl, {
							label: wp.i18n.__( 'Dataset ID', 'yet-one-more-sheep' ),
							help: wp.i18n.__( '0 uses the default published catalog.', 'yet-one-more-sheep' ),
							type: 'number',
							min: 0,
							value: String(attributes.datasetId || 0),
							onChange: function (value) {
								var parsed = parseInt(value, 10);
								props.setAttributes({ datasetId: isNaN(parsed) || parsed < 0 ? 0 : parsed });
							}
						}),
						el(wp.components.SelectControl, {
							label: wp.i18n.__( 'Layout override', 'yet-one-more-sheep' ),
							value: attributes.layoutOverride || '',
							options: [
								{ label: wp.i18n.__( 'Dataset setting', 'yet-one-more-sheep' ), value: '' },
								{ label: wp.i18n.__( 'Table', 'yet-one-more-sheep' ), value: 'table' },
								{ label: wp.i18n.__( 'Grid', 'yet-one-more-sheep' ), value: 'grid' }
							],
							onChange: function (value) {
								props.setAttributes({ layoutOverride: value || '' });
							}
						}),
						el(wp.components.SelectControl, {
							label: wp.i18n.__( 'Full bleed', 'yet-one-more-sheep' ),
							value: attributes.fullBleed || '',
							options: [
								{ label: wp.i18n.__( 'Dataset setting', 'yet-one-more-sheep' ), value: '' },
								{ label: wp.i18n.__( 'On', 'yet-one-more-sheep' ), value: 'on' },
								{ label: wp.i18n.__( 'Off', 'yet-one-more-sheep' ), value: 'off' }
							],
							onChange: function (value) {
								props.setAttributes({ fullBleed: value || '' });
							}
						})
					)
				),
				typeof ServerSideRender === 'function'
					? el(ServerSideRender, { block: 'yom-sheep/catalog', attributes: attributes })
					: el('p', null, wp.i18n.__( 'Yet One More SheeP Catalog', 'yet-one-more-sheep' ))
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
