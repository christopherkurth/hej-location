/**
 * Server-side preview shared by the blocks.
 */
import { Placeholder, Spinner } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';

/**
 * Preview through the block's own render callback, so the editor shows
 * exactly what the front end shows (nothing for private locations).
 *
 * @param {Object} props            Props.
 * @param {string} props.block      Block name.
 * @param {Object} props.attributes Attributes.
 * @param {Object} props.icon       Icon of the placeholder.
 * @param {string} props.label      Label of the placeholder.
 * @param {string} props.empty      Text when nothing would be shown.
 * @param {Object} [props.query]    Additional query arguments (post_id).
 * @return {Element} Preview.
 */
export default function Preview( {
	block,
	attributes,
	icon,
	label,
	empty,
	query,
} ) {
	return (
		<ServerSideRender
			block={ block }
			attributes={ attributes }
			urlQueryArgs={ query }
			skipBlockSupportAttributes
			LoadingResponsePlaceholder={ () => (
				<Placeholder icon={ icon } label={ label }>
					<Spinner />
				</Placeholder>
			) }
			EmptyResponsePlaceholder={ () => (
				<Placeholder icon={ icon } label={ label }>
					{ empty }
				</Placeholder>
			) }
		/>
	);
}
