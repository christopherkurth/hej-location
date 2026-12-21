/**
 * A small detail chip with a hint.
 *
 * Mouse and keyboard get the hint as a tooltip (hover, focus). Touch has
 * neither, so a tap opens the same hint in a popover.
 */
import { Icon, Popover, Tooltip } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';

/**
 * Chip.
 *
 * @param {Object}  props        Props.
 * @param {Element} props.icon   Icon.
 * @param {string}  props.text   Visible text (empty: icon only).
 * @param {string}  props.hint   Full text: tooltip, popover and accessible name.
 * @param {string}  [props.tone] Colour: '' (neutral), 'success' or 'warning'.
 * @return {Element} Element.
 */
export default function Chip( { icon, text = '', hint, tone = '' } ) {
	const [ anchor, setAnchor ] = useState( null );
	const [ open, setOpen ] = useState( false );
	const pointer = useRef( '' );

	// A tap anywhere else closes the popover. Its own focus-outside handling
	// does not help: the popover never takes the focus, and iOS does not
	// focus buttons on tap.
	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}

		function close( event ) {
			if ( anchor && ! anchor.contains( event.target ) ) {
				setOpen( false );
			}
		}

		function escape( event ) {
			if ( 'Escape' === event.key ) {
				setOpen( false );
			}
		}

		document.addEventListener( 'pointerdown', close );
		document.addEventListener( 'keydown', escape );

		return () => {
			document.removeEventListener( 'pointerdown', close );
			document.removeEventListener( 'keydown', escape );
		};
	}, [ open, anchor ] );

	function onClick() {
		// Mouse and keyboard already see the tooltip.
		if ( 'touch' === pointer.current || 'pen' === pointer.current ) {
			setOpen( ! open );
		}

		pointer.current = '';
	}

	return (
		<>
			{ /* Same text as aria-label: Tooltip then adds no aria-describedby, so it is read once. */ }
			<Tooltip text={ hint }>
				<button
					type="button"
					ref={ setAnchor }
					className={ [
						'hej-location-chip',
						text ? '' : 'is-icon-only',
						tone ? `is-${ tone }` : '',
					]
						.filter( Boolean )
						.join( ' ' ) }
					aria-label={ hint }
					onPointerDown={ ( event ) => {
						pointer.current = event.pointerType;
					} }
					onClick={ onClick }
				>
					<Icon icon={ icon } size={ 16 } />
					{ text && <span aria-hidden="true">{ text }</span> }
				</button>
			</Tooltip>
			{ open && anchor && (
				<Popover
					anchor={ anchor }
					placement="top"
					focusOnMount={ false }
					onClose={ () => setOpen( false ) }
					className="hej-location-chip__popover"
				>
					{ /* The button already carries this text for screen readers. */ }
					<div aria-hidden="true">{ hint }</div>
				</Popover>
			) }
		</>
	);
}
