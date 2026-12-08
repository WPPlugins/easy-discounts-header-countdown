/**
 * "Countdown Timer" block — editor side. Server-rendered; no build step.
 */
(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element) {
		return;
	}

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = (wp.blockEditor || wp.editor).InspectorControls;
	var useBlockProps = wp.blockEditor && wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var Placeholder = wp.components.Placeholder;
	var ServerSideRender = wp.serverSideRender;
	var data = window.UBWC_BLOCK || { campaigns: [], newUrl: '' };

	wp.blocks.registerBlockType('ubwc/countdown-timer', {
		apiVersion: 2,
		title: __('Countdown Timer', 'easy-discounts-header-countdown'),
		description: __('Shows one of your countdown campaigns.', 'easy-discounts-header-countdown'),
		category: 'widgets',
		icon: 'clock',
		keywords: ['countdown', 'timer', 'sale'],
		attributes: {
			id: { type: 'number', default: 0 }
		},
		edit: function (props) {
			var blockProps = useBlockProps ? useBlockProps() : {};
			var options = data.campaigns.map(function (c) {
				return { value: String(c.value), label: c.label };
			});

			var picker = el(SelectControl, {
				label: __('Campaign', 'easy-discounts-header-countdown'),
				value: String(props.attributes.id || 0),
				options: options,
				onChange: function (value) {
					props.setAttributes({ id: parseInt(value, 10) || 0 });
				}
			});

			var preview = ServerSideRender
				? el(ServerSideRender, { block: 'ubwc/countdown-timer', attributes: props.attributes })
				: null;

			if (!props.attributes.id) {
				preview = el(
					Placeholder,
					{
						icon: 'clock',
						label: __('Countdown Timer', 'easy-discounts-header-countdown'),
						instructions: __('Shows every campaign that targets the product being viewed. Pick a campaign in the sidebar to show one everywhere.', 'easy-discounts-header-countdown')
					},
					picker
				);
			}

			return el(
				'div',
				blockProps,
				el(InspectorControls, null, el(PanelBody, { title: __('Countdown', 'easy-discounts-header-countdown') }, picker)),
				preview
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
