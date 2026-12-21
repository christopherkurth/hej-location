/**
 * Editor of the block hej-location/post-location.
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { mapMarker } from '../lib/icons';
import Preview from './preview';

/**
 * Block editor.
 *
 * @param {Object}                       props               Props.
 * @param {Object}                       props.attributes    Attributes.
 * @param {(attributes: Object) => void} props.setAttributes Setter.
 * @param {Object}                       props.context       Block context (postId in a query loop).
 * @return {Element} Editor.
 */
export default function PostLocationEdit( {
	attributes,
	setAttributes,
	context,
} ) {
	const { showIcon, format } = attributes;
	const postId = context && context.postId ? context.postId : undefined;

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Post location', 'hej-location' ) }>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show map marker', 'hej-location' ) }
						checked={ showIcon }
						onChange={ ( value ) =>
							setAttributes( { showIcon: value } )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Format', 'hej-location' ) }
						help={ __(
							'A typed place name is always shown as typed.',
							'hej-location'
						) }
						value={ format }
						options={ [
							{
								value: 'setting',
								label: __(
									'As in the settings',
									'hej-location'
								),
							},
							{
								value: 'locality_country',
								label: __( 'Place, Country', 'hej-location' ),
							},
							{
								value: 'locality_region_country',
								label: __(
									'Place, Region, Country',
									'hej-location'
								),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { format: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<Preview
				block="hej-location/post-location"
				attributes={ attributes }
				query={ postId ? { post_id: postId } : undefined }
				icon={ mapMarker }
				label={ __( 'Post location', 'hej-location' ) }
				empty={ __(
					'No public location. A private or missing location shows nothing; a new one appears after saving.',
					'hej-location'
				) }
			/>
		</div>
	);
}
