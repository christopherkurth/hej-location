/**
 * Blocks: dot map, current location, post location.
 *
 * All three are dynamic: PHP renders them through the plugin's renderers
 * (src/Blocks/Blocks.php), the editor shows that output with
 * ServerSideRender. block.json lives in blocks/ next to the PHP side.
 */
import { registerBlockType } from '@wordpress/blocks';

import mapMetadata from '../../blocks/map/block.json';
import currentMetadata from '../../blocks/current/block.json';
import postLocationMetadata from '../../blocks/post-location/block.json';
import { clock, globe, mapMarker } from '../lib/icons';
import MapEdit from './map';
import CurrentEdit from './current';
import PostLocationEdit from './post-location';

registerBlockType( mapMetadata.name, {
	...mapMetadata,
	icon: globe,
	edit: MapEdit,
	save: () => null,
} );

registerBlockType( currentMetadata.name, {
	...currentMetadata,
	icon: clock,
	edit: CurrentEdit,
	save: () => null,
} );

registerBlockType( postLocationMetadata.name, {
	...postLocationMetadata,
	icon: mapMarker,
	edit: PostLocationEdit,
	save: () => null,
} );
