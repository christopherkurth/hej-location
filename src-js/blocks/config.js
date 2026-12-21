/**
 * Configuration of the blocks from PHP (window.hejLocationBlocks).
 */

/**
 * @typedef {Object} BlocksConfig
 * @property {Array<{code: string, name: string}>}  countries      Countries in the site language.
 * @property {number}                               maxCountries   Most countries of one map.
 * @property {string[]}                             continents     Continent codes.
 * @property {Array<{slug: string, label: string}>} postTypes      Enabled post types.
 * @property {boolean}                              currentEnabled Whether the current location is in use.
 */

/** @type {BlocksConfig} */
const config = {
	countries: [],
	maxCountries: 20,
	continents: [],
	postTypes: [],
	currentEnabled: false,
	...( window.hejLocationBlocks || {} ),
};

export default config;
