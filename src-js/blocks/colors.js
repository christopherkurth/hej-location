/**
 * Colours of the map block: theme palette entries are stored as their CSS
 * variable, so a changed theme colour follows; custom colours as typed.
 */
import { useSettings } from '@wordpress/block-editor';

/**
 * CSS variable of a palette entry.
 *
 * @param {string} slug Slug.
 * @return {string} Variable.
 */
const presetVar = ( slug ) => 'var(--wp--preset--color--' + slug + ')';

/**
 * The palette of the editor (theme, default and custom entries).
 *
 * @return {Array<{slug: string, color: string, name: string}>} Palette.
 */
export function usePalette() {
	const [ custom, theme, defaults ] = useSettings(
		'color.palette.custom',
		'color.palette.theme',
		'color.palette.default'
	);

	return [ ...( theme || [] ), ...( custom || [] ), ...( defaults || [] ) ];
}

/**
 * Stored value for a picked colour.
 *
 * @param {string|undefined}                     color   Picked colour.
 * @param {Array<{slug: string, color: string}>} palette Palette.
 * @return {string} Value to store.
 */
export function toStored( color, palette ) {
	if ( ! color ) {
		return '';
	}

	const entry = palette.find(
		( item ) => item.color.toLowerCase() === color.toLowerCase()
	);

	return entry ? presetVar( entry.slug ) : color;
}

/**
 * Colour for the picker from a stored value.
 *
 * @param {string}                               stored  Stored value.
 * @param {Array<{slug: string, color: string}>} palette Palette.
 * @return {string|undefined} Colour.
 */
export function fromStored( stored, palette ) {
	if ( ! stored ) {
		return undefined;
	}

	const entry = palette.find( ( item ) => presetVar( item.slug ) === stored );

	return entry ? entry.color : stored;
}
