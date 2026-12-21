/**
 * Precision levels: order, suggestions and labels.
 *
 * The order comes from PHP (Precision::rank()), so both sides agree on
 * which level is coarser.
 */
import config from './config';

const LEVELS = config.precisions || [];

/**
 * Position of a level from fine (0) to coarse (3).
 *
 * @param {string} value Precision value.
 * @return {number} Rank.
 */
export function rank( value ) {
	const level = LEVELS.find( ( item ) => item.value === value );

	return level ? level.rank : 1;
}

/**
 * The coarser of two levels.
 *
 * @param {string} a First level.
 * @param {string} b Second level.
 * @return {string} Coarser level.
 */
export function coarser( a, b ) {
	return rank( a ) >= rank( b ) ? a : b;
}

/**
 * A level, but never finer than the storage precision.
 *
 * @param {string} value Precision value.
 * @return {string} Allowed level.
 */
export function allowed( value ) {
	return coarser( value, config.storagePrecision || 'exact' );
}

/**
 * Suggested level for a new location: never finer than the default output
 * precision (privacy first) nor the storage precision.
 *
 * @param {string} level Level the source alone would allow.
 * @return {string} Suggested level.
 */
export function suggest( level ) {
	return allowed( coarser( level, config.defaultPrecision || 'locality' ) );
}

/**
 * Level for a GPS accuracy in metres (thresholds from PHP, filterable).
 *
 * @param {number} metres Accuracy radius.
 * @return {string} Level.
 */
export function fromAccuracy( metres ) {
	const limits = config.thresholds || {
		exact: 100,
		locality: 5000,
		region: 50000,
	};

	if ( metres <= limits.exact ) {
		return 'exact';
	}

	if ( metres <= limits.locality ) {
		return 'locality';
	}

	return metres <= limits.region ? 'region' : 'country';
}

/**
 * Options for a select, finer levels than the storage precision disabled.
 *
 * @return {Array<Object>} Options.
 */
export function options() {
	const storage = rank( config.storagePrecision || 'exact' );

	return LEVELS.map( ( level ) => ( {
		value: level.value,
		label: `${ level.label } (${ level.description })`,
		disabled: level.rank < storage,
	} ) );
}

/**
 * Translated name of a level.
 *
 * @param {string} value Precision value.
 * @return {string} Label.
 */
export function label( value ) {
	const level = LEVELS.find( ( item ) => item.value === value );

	return level ? level.label : value;
}

/**
 * Translated hint how precise a level is ("about 10 km").
 *
 * @param {string} value Precision value.
 * @return {string} Description.
 */
export function description( value ) {
	const level = LEVELS.find( ( item ) => item.value === value );

	return level ? level.description : '';
}
