/**
 * WYSIWYG editors inside repeater and flexible content rows.
 *
 * Top level editors are created by PHP (`wp_editor`). Editors in rows cannot be: they are cloned, moved and removed in
 * the browser, so PHP renders a plain textarea (`textarea.nsol-wysiwyg`) and the editor is created here with
 * `wp.editor.initialize`. TinyMCE does not survive being moved in the DOM, so editors are removed before a row moves
 * and created again afterwards.
 */

function settingsFor( textarea ) {
	const tabs = textarea.dataset.tabs || 'all';
	const basic = textarea.dataset.toolbar === 'basic';
	return {
		tinymce: tabs === 'text' ? false : basic ? { toolbar1: 'bold,italic,underline,link,unlink,bullist,numlist,undo,redo', toolbar2: '' } : true,
		quicktags: tabs !== 'visual',
		mediaButtons: textarea.dataset.media === '1',
	};
}

function api() {
	return window.wp?.editor;
}

function inRow( root ) {
	return Array.from( root.querySelectorAll( 'textarea.nsol-wysiwyg' ) );
}

export function initEditors( root = document ) {
	if ( ! api()?.initialize ) {
		return;
	}
	inRow( root ).forEach( ( textarea ) => {
		if ( textarea.dataset.nsolInit || ! textarea.id ) {
			return;
		}
		textarea.dataset.nsolInit = '1';
		api().initialize( textarea.id, settingsFor( textarea ) );
	} );
}

export function teardown( root ) {
	if ( ! api()?.remove ) {
		return;
	}
	if ( window.tinyMCE?.triggerSave ) {
		window.tinyMCE.triggerSave();
	}
	inRow( root ).forEach( ( textarea ) => {
		if ( textarea.dataset.nsolInit ) {
			api().remove( textarea.id );
			delete textarea.dataset.nsolInit;
		}
	} );
}

export function bindEditorEvents() {
	document.addEventListener( 'nsol:row-before-move', ( e ) => teardown( e.target ) );
	document.addEventListener( 'nsol:row-removing', ( e ) => teardown( e.target ) );
	document.addEventListener( 'nsol:row-after-move', ( e ) => initEditors( e.target ) );
	document.addEventListener( 'nsol:row-values-copied', ( e ) => {
		// A duplicate's editors were created before its text was copied in; push the text into them.
		inRow( e.target ).forEach( ( textarea ) => {
			const editor = window.tinyMCE?.get?.( textarea.id );
			if ( editor ) {
				editor.setContent( textarea.value );
			}
		} );
	} );
}
