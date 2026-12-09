(function (wp) {
	if (!wp || !wp.blocks || !wp.element || !wp.i18n || !wp.blockEditor || !wp.components) {
		return;
	}
	var el = wp.element.createElement;
	var ssrModule = wp.serverSideRender || {};
	var ServerSideRender = ssrModule.ServerSideRender || ssrModule.default || ssrModule;

	wp.blocks.registerBlockType('yom-sheep/catalog', {
		title: wp.i18n.__( 'Yet One More SheeP Catalog', 'yom-sheep' ),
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
						{ title: wp.i18n.__( 'Yet One More SheeP', 'yom-sheep' ), initialOpen: true },
						el(wp.components.TextControl, {
							label: wp.i18n.__( 'Dataset ID', 'yom-sheep' ),
							help: wp.i18n.__( '0 uses the published dataset.', 'yom-sheep' ),
							type: 'number',
							min: 0,
							value: String(attributes.datasetId || 0),
							onChange: function (value) {
								var parsed = parseInt(value, 10);
								props.setAttributes({ datasetId: isNaN(parsed) || parsed < 0 ? 0 : parsed });
							}
						}),
						el(wp.components.SelectControl, {
							label: wp.i18n.__( 'Layout override', 'yom-sheep' ),
							value: attributes.layoutOverride || '',
							options: [
								{ label: wp.i18n.__( 'Dataset setting', 'yom-sheep' ), value: '' },
								{ label: wp.i18n.__( 'Table', 'yom-sheep' ), value: 'table' },
								{ label: wp.i18n.__( 'Grid', 'yom-sheep' ), value: 'grid' }
							],
							onChange: function (value) {
								props.setAttributes({ layoutOverride: value || '' });
							}
						}),
						el(wp.components.SelectControl, {
							label: wp.i18n.__( 'Full bleed', 'yom-sheep' ),
							value: attributes.fullBleed || '',
							options: [
								{ label: wp.i18n.__( 'Dataset setting', 'yom-sheep' ), value: '' },
								{ label: wp.i18n.__( 'On', 'yom-sheep' ), value: 'on' },
								{ label: wp.i18n.__( 'Off', 'yom-sheep' ), value: 'off' }
							],
							onChange: function (value) {
								props.setAttributes({ fullBleed: value || '' });
							}
						})
					)
				),
				typeof ServerSideRender === 'function'
					? el(ServerSideRender, { block: 'yom-sheep/catalog', attributes: attributes })
					: el('p', null, wp.i18n.__( 'Yet One More SheeP Catalog', 'yom-sheep' ))
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
