/**
 * Editor of the block hej-location/current.
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { clock } from '../lib/icons';
import config from './config';
import Preview from './preview';

/**
 * Block editor.
 *
 * @param {Object}                       props               Props.
 * @param {Object}                       props.attributes    Attributes.
 * @param {(attributes: Object) => void} props.setAttributes Setter.
 * @return {Element} Editor.
 */
export default function CurrentEdit( { attributes, setAttributes } ) {
	const { prefix, stalePrefix, showTime } = attributes;

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Current location', 'hej-location' ) }>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Prefix', 'hej-location' ) }
						help={ __(
							'Text before the place. Empty: "Currently in".',
							'hej-location'
						) }
						value={ prefix }
						onChange={ ( value ) =>
							setAttributes( { prefix: value } )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Prefix after the period',
							'hej-location'
						) }
						help={ __(
							'Text before the place once the period is over. Empty: "Last in".',
							'hej-location'
						) }
						value={ stalePrefix }
						onChange={ ( value ) =>
							setAttributes( { stalePrefix: value } )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Show time', 'hej-location' ) }
						value={ showTime }
						options={ [
							{
								value: 'auto',
								label: __(
									'Only after the period',
									'hej-location'
								),
							},
							{
								value: 'always',
								label: __( 'Always', 'hej-location' ),
							},
							{
								value: 'never',
								label: __( 'Never', 'hej-location' ),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { showTime: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<Preview
				block="hej-location/current"
				attributes={ attributes }
				icon={ clock }
				label={ __( 'Current location', 'hej-location' ) }
				empty={
					config.currentEnabled
						? __(
								'No current location is set. Visitors see nothing until one is set.',
								'hej-location'
							)
						: __(
								'The current location is switched off on this site.',
								'hej-location'
							)
				}
			/>
		</div>
	);
}
