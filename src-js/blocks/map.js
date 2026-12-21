/**
 * Editor of the block hej-location/map.
 */
import {
	InspectorControls,
	PanelColorSettings,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	CheckboxControl,
	FormTokenField,
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { globe } from '../lib/icons';
import config from './config';
import { fromStored, toStored, usePalette } from './colors';
import Preview from './preview';

/**
 * Names of the continent codes.
 *
 * @return {Object<string, string>} Names.
 */
const continentNames = () => ( {
	EU: __( 'Europe', 'hej-location' ),
	AS: __( 'Asia', 'hej-location' ),
	AF: __( 'Africa', 'hej-location' ),
	NA: __( 'North America', 'hej-location' ),
	SA: __( 'South America', 'hej-location' ),
	OC: __( 'Oceania', 'hej-location' ),
} );

/**
 * Country code for a token: a name from the suggestions or a typed code.
 *
 * @param {string} token Token.
 * @return {string} Code or ''.
 */
function codeOf( token ) {
	const value = String( token ).trim().toLowerCase();
	const country = config.countries.find(
		( item ) =>
			item.name.toLowerCase() === value ||
			item.code.toLowerCase() === value
	);

	return country ? country.code : '';
}

/**
 * Name of a country code.
 *
 * @param {string} code Code.
 * @return {string} Name, the code itself if unknown.
 */
function nameOf( code ) {
	const country = config.countries.find( ( item ) => item.code === code );

	return country ? country.name : code;
}

/**
 * Block editor.
 *
 * @param {Object}                       props               Props.
 * @param {Object}                       props.attributes    Attributes.
 * @param {(attributes: Object) => void} props.setAttributes Setter.
 * @return {Element} Editor.
 */
export default function MapEdit( { attributes, setAttributes } ) {
	const {
		regionType,
		continent,
		countries,
		density,
		postTypes,
		showCurrent,
		legend,
		borders,
		label,
		landColor,
		accentColor,
		currentColor,
	} = attributes;
	const palette = usePalette();
	const names = continentNames();

	/**
	 * Setter for a colour attribute.
	 *
	 * @param {string} key Attribute.
	 * @return {(color: string) => void} Change handler.
	 */
	const colorSetter = ( key ) => ( color ) =>
		setAttributes( { [ key ]: toStored( color, palette ) } );

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Map', 'hej-location' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Section', 'hej-location' ) }
						value={ regionType }
						options={ [
							{
								value: 'world',
								label: __( 'World', 'hej-location' ),
							},
							{
								value: 'continent',
								label: __( 'Continent', 'hej-location' ),
							},
							{
								value: 'countries',
								label: __( 'Countries', 'hej-location' ),
							},
							{
								value: 'auto',
								label: __(
									'Automatic (around all places)',
									'hej-location'
								),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { regionType: value } )
						}
					/>
					{ 'continent' === regionType && (
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Continent', 'hej-location' ) }
							value={ continent }
							options={ config.continents.map( ( code ) => ( {
								value: code,
								label: names[ code ] || code,
							} ) ) }
							onChange={ ( value ) =>
								setAttributes( { continent: value } )
							}
						/>
					) }
					{ 'countries' === regionType && (
						<FormTokenField
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							__experimentalExpandOnFocus
							label={ __( 'Countries', 'hej-location' ) }
							value={ countries }
							suggestions={ config.countries
								.filter(
									( item ) =>
										! countries.includes( item.code )
								)
								.map( ( item ) => item.name ) }
							displayTransform={ nameOf }
							maxLength={ config.maxCountries }
							__experimentalValidateInput={ ( token ) =>
								'' !== codeOf( token )
							}
							__experimentalShowHowTo={ false }
							onChange={ ( tokens ) =>
								setAttributes( {
									countries: [
										...new Set(
											tokens
												.map( ( token ) =>
													codeOf(
														'object' ===
															typeof token
															? token.value
															: token
													)
												)
												.filter( Boolean )
										),
									],
								} )
							}
							help={ sprintf(
								/* translators: %d: most countries of one map */
								__(
									'Search by name. Only these countries are drawn, up to %d.',
									'hej-location'
								),
								config.maxCountries
							) }
						/>
					) }
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Density', 'hej-location' ) }
						value={ density }
						options={ [
							{
								value: 'coarse',
								label: __( 'Coarse', 'hej-location' ),
							},
							{
								value: 'normal',
								label: __( 'Normal', 'hej-location' ),
							},
							{
								value: 'fine',
								label: __( 'Fine', 'hej-location' ),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { density: value } )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Label', 'hej-location' ) }
						help={ __(
							'Name of the map for screen readers. Empty: "Map of post locations".',
							'hej-location'
						) }
						value={ label }
						onChange={ ( value ) =>
							setAttributes( { label: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show legend', 'hej-location' ) }
						checked={ legend }
						onChange={ ( value ) =>
							setAttributes( { legend: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show country borders', 'hej-location' ) }
						help={ __(
							'A narrow gap on maps of a few countries, a darker line on continents and the world.',
							'hej-location'
						) }
						checked={ borders }
						onChange={ ( value ) =>
							setAttributes( { borders: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show current location', 'hej-location' ) }
						help={
							config.currentEnabled
								? __(
										'At its public level, while it is within its period.',
										'hej-location'
									)
								: __(
										'The current location is switched off on this site.',
										'hej-location'
									)
						}
						checked={ showCurrent }
						onChange={ ( value ) =>
							setAttributes( { showCurrent: value } )
						}
					/>
				</PanelBody>
				{ config.postTypes.length > 1 && (
					<PanelBody
						title={ __( 'Content types', 'hej-location' ) }
						initialOpen={ false }
					>
						<p>
							{ __(
								'None selected: all enabled content types.',
								'hej-location'
							) }
						</p>
						{ config.postTypes.map( ( type ) => (
							<CheckboxControl
								__nextHasNoMarginBottom
								key={ type.slug }
								label={ type.label }
								checked={ postTypes.includes( type.slug ) }
								onChange={ ( checked ) =>
									setAttributes( {
										postTypes: checked
											? [ ...postTypes, type.slug ]
											: postTypes.filter(
													( slug ) =>
														slug !== type.slug
												),
									} )
								}
							/>
						) ) }
					</PanelBody>
				) }
			</InspectorControls>
			<InspectorControls>
				<PanelColorSettings
					initialOpen={ false }
					title={ __( 'Map colours', 'hej-location' ) }
					colorSettings={ [
						{
							label: __( 'Land', 'hej-location' ),
							value: fromStored( landColor, palette ),
							onChange: colorSetter( 'landColor' ),
						},
						{
							label: __( 'Accent (places)', 'hej-location' ),
							value: fromStored( accentColor, palette ),
							onChange: colorSetter( 'accentColor' ),
						},
						{
							label: __( 'Current location', 'hej-location' ),
							value: fromStored( currentColor, palette ),
							onChange: colorSetter( 'currentColor' ),
						},
					] }
				/>
			</InspectorControls>
			<Preview
				block="hej-location/map"
				attributes={ attributes }
				icon={ globe }
				label={ __( 'Dot map', 'hej-location' ) }
				empty={ __( 'The map data is missing.', 'hej-location' ) }
			/>
		</div>
	);
}
