import { useRef, useState } from '@wordpress/element';

/**
 * Native HTML5 drag and drop sorting. Spread `handleProps(i)` on the drag handle and
 * `rowProps(i)` on the row that receives drops.
 *
 * @param {Function} onMove Called with (from, to).
 */
export function useDragSort( onMove ) {
	const from = useRef( null );
	const [ overIndex, setOverIndex ] = useState( null );

	return {
		overIndex,
		handleProps: ( index ) => ( {
			draggable: true,
			onDragStart: ( e ) => {
				from.current = index;
				e.dataTransfer.effectAllowed = 'move';
				e.dataTransfer.setData( 'text/plain', String( index ) );
				const row = e.currentTarget.closest( '[data-sortable-row]' );
				if ( row && e.dataTransfer.setDragImage ) {
					e.dataTransfer.setDragImage( row, 10, 10 );
				}
			},
			onDragEnd: () => {
				from.current = null;
				setOverIndex( null );
			},
		} ),
		rowProps: ( index ) => ( {
			'data-sortable-row': true,
			onDragOver: ( e ) => {
				if ( from.current === null ) {
					return;
				}
				e.preventDefault();
				e.dataTransfer.dropEffect = 'move';
				if ( overIndex !== index ) {
					setOverIndex( index );
				}
			},
			onDrop: ( e ) => {
				if ( from.current === null ) {
					return;
				}
				e.preventDefault();
				const start = from.current;
				from.current = null;
				setOverIndex( null );
				onMove( start, index );
			},
		} ),
	};
}
