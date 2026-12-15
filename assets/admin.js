/* AI SEO Meta Writer: bulk screen and settings helpers. No build step. */
( function () {
	'use strict';

	var C = window.AIMW || {};
	var apiFetch = window.wp && window.wp.apiFetch;

	/* ---------- tiny DOM helper (always textContent, never innerHTML) ---------- */
	function h( tag, attrs, kids ) {
		var el = document.createElement( tag );
		attrs = attrs || {};
		Object.keys( attrs ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( v === null || v === undefined || v === false ) return;
			if ( k === 'class' ) el.className = v;
			else if ( k === 'text' ) el.textContent = v;
			else if ( k.indexOf( 'on' ) === 0 ) el.addEventListener( k.slice( 2 ), v );
			else if ( k === 'value' ) el.value = v;
			else if ( k === 'checked' ) el.checked = !! v;
			else el.setAttribute( k, v === true ? '' : v );
		} );
		( kids || [] ).forEach( function ( kid ) {
			if ( kid === null || kid === undefined || kid === false ) return;
			el.appendChild( typeof kid === 'string' ? document.createTextNode( kid ) : kid );
		} );
		return el;
	}

	function sleep( ms ) {
		return new Promise( function ( r ) {
			setTimeout( r, ms );
		} );
	}

	function errText( e ) {
		return ( e && e.message ) || 'Request failed.';
	}

	/* ---------- settings page ---------- */
	function initSettings() {
		var btn = document.getElementById( 'aimw-test' );
		var out = document.getElementById( 'aimw-test-result' );
		if ( ! btn ) return;
		btn.addEventListener( 'click', function () {
			out.className = 'aimw-test-result';
			out.textContent = 'Testing...';
			var form = btn.closest( 'form' );
			var picked = form.querySelector( 'input[name$="[provider]"]:checked' );
			var provider = picked ? picked.value : '';
			var model = form.querySelector( 'input[name$="[models][' + provider + ']"]' );
			var key = form.querySelector( 'input[name$="[' + provider + ']"][type=password]' );
			apiFetch( { path: '/aimw/v1/test', method: 'POST', data: {
				provider: provider,
				model: model ? model.value : '',
				key: key ? key.value : '',
			} } )
				.then( function ( r ) {
					out.className = 'aimw-test-result is-ok';
					out.textContent = r.message;
				} )
				.catch( function ( e ) {
					out.className = 'aimw-test-result is-bad';
					out.textContent = errText( e );
				} );
		} );
	}

	/* ---------- bulk page ---------- */
	var state = {
		postType: Object.keys( C.postTypes || { post: 1 } )[ 0 ],
		missing: 'any',
		term: '',
		search: '',
		page: 1,
		perPage: 20,
		items: [],
		total: 0,
		pages: 0,
		rows: {}, // id -> { item, draft, status, msg, selected }
		running: false,
		stop: false,
		lastBatch: null,
	};

	var ui = {};

	function initBulk() {
		var app = document.getElementById( 'aimw-app' );
		if ( ! app ) return;
		app.textContent = '';

		if ( C.provider === 'demo' ) {
			app.appendChild(
				h( 'div', { class: 'notice notice-warning inline aimw-demo-note' }, [
					h( 'p', {}, [
						h( 'strong', { text: 'Demo mode: no AI is used. ' } ),
						'Drafts are copied from the post title and first sentences so you can try the screens. Keywords are saved but not written into the text. ',
						h( 'a', { href: C.settingsUrl, text: 'Add a free Gemini key in Settings' } ),
						' for real AI titles and descriptions.',
					] ),
				] )
			);
		}
		if ( ! C.hasKey ) {
			app.appendChild(
				h( 'div', { class: 'notice notice-info inline aimw-nokey' }, [
					h( 'p', {}, [
						'No API key saved for ' + C.providerLbl + '. ',
						h( 'a', { href: C.settingsUrl, text: 'Add a key in Settings' } ),
						' or switch to Demo mode to try the workflow.',
					] ),
				] )
			);
		}

		// Toolbar.
		var typeSel = h( 'select', { id: 'aimw-type', onchange: function () {
			state.postType = this.value;
			state.term = '';
			state.page = 1;
			loadTerms();
			load();
		} } );
		Object.keys( C.postTypes ).forEach( function ( k ) {
			typeSel.appendChild( h( 'option', { value: k, text: C.postTypes[ k ] } ) );
		} );

		var missSel = h( 'select', { id: 'aimw-missing', onchange: function () {
			state.missing = this.value;
			state.page = 1;
			load();
		} }, [
			h( 'option', { value: 'any', text: 'Missing title or description' } ),
			h( 'option', { value: 'title', text: 'Missing SEO title' } ),
			h( 'option', { value: 'description', text: 'Missing meta description' } ),
			h( 'option', { value: 'all', text: 'All items' } ),
		] );

		ui.termSel = h( 'select', { id: 'aimw-term', onchange: function () {
			state.term = this.value;
			state.page = 1;
			load();
		} } );

		var search = h( 'input', { type: 'search', placeholder: 'Search titles', onkeydown: function ( e ) {
			if ( e.key === 'Enter' ) {
				state.search = this.value;
				state.page = 1;
				load();
			}
		} } );

		var chip = h( 'a', { class: 'aimw-chip', href: C.settingsUrl, title: 'Change in Settings' }, [
			h( 'span', { class: 'aimw-dot' + ( C.hasKey ? ' is-ok' : '' ) } ),
			C.providerLbl + ( C.provider === 'demo' ? '' : ' · ' + C.model ),
		] );

		app.appendChild(
			h( 'div', { class: 'aimw-toolbar' }, [
				h( 'div', { class: 'aimw-filters' }, [
					label( 'Type', typeSel ),
					label( 'Show', missSel ),
					label( 'Category', ui.termSel ),
					label( 'Search', search ),
				] ),
				chip,
			] )
		);

		// Action bar.
		ui.genBtn = h( 'button', { class: 'button button-primary', onclick: generateSelected, text: 'Generate' } );
		ui.saveBtn = h( 'button', { class: 'button aimw-save', onclick: saveSelected, text: 'Save to ' + C.seoLabel } );
		ui.stopBtn = h( 'button', { class: 'button aimw-stop', onclick: function () {
			state.stop = true;
		}, text: 'Stop', hidden: true } );
		ui.progress = h( 'div', { class: 'aimw-progress', hidden: true }, [ h( 'span' ) ] );
		ui.progressText = h( 'span', { class: 'aimw-progress-text', 'aria-live': 'polite' } );
		ui.batchWrap = h( 'span', { class: 'aimw-batches' } );

		app.appendChild(
			h( 'div', { class: 'aimw-actions' }, [
				ui.genBtn,
				ui.saveBtn,
				ui.stopBtn,
				ui.progress,
				ui.progressText,
				ui.batchWrap,
			] )
		);

		// One keyword for many pages.
		ui.bulkKw = h( 'input', { type: 'text', class: 'aimw-bulk-kw-in', placeholder: 'e.g. emergency plumber london', 'aria-label': 'Keyword for selected items', onkeydown: function ( e ) {
			if ( e.key === 'Enter' ) applyBulkKeyword();
		} } );
		ui.bulkKwBtn = h( 'button', { class: 'button', text: 'Apply to selected', onclick: applyBulkKeyword } );
		app.appendChild(
			h( 'div', { class: 'aimw-bulk-kw' }, [
				h( 'span', { class: 'aimw-bulk-kw-label', text: 'Same keyword for many pages:' } ),
				ui.bulkKw,
				ui.bulkKwBtn,
				h( 'button', { class: 'button-link', text: 'Clear keywords on selected', onclick: function () {
					selectedIds().forEach( function ( id ) {
						state.rows[ id ].keyword = '';
						state.rows[ id ].keywordUser = false;
					} );
					renderRows();
				} } ),
			] )
		);

		// Table.
		ui.selAll = h( 'input', { type: 'checkbox', 'aria-label': 'Select all', onchange: function () {
			var on = this.checked;
			state.items.forEach( function ( it ) {
				state.rows[ it.id ].selected = on;
			} );
			renderRows();
		} } );
		ui.tbody = h( 'tbody' );
		app.appendChild(
			h( 'table', { class: 'widefat aimw-table' }, [
				h( 'thead', {}, [
					h( 'tr', {}, [
						h( 'td', { class: 'check-column' }, [ ui.selAll ] ),
						h( 'th', { class: 'aimw-col-post', text: 'Page' } ),
						h( 'th', { class: 'aimw-col-current', text: 'Current in ' + C.seoLabel } ),
						h( 'th', { class: 'aimw-col-new', text: 'New (edit before saving)' } ),
						h( 'th', { class: 'aimw-col-status', text: 'Status' } ),
					] ),
				] ),
				ui.tbody,
			] )
		);

		ui.pager = h( 'div', { class: 'aimw-pager' } );
		app.appendChild( ui.pager );

		loadTerms();
		load();
		loadBatches();
	}

	function label( text, control ) {
		return h( 'label', { class: 'aimw-field' }, [ h( 'span', { text: text } ), control ] );
	}

	function loadTerms() {
		ui.termSel.textContent = '';
		ui.termSel.appendChild( h( 'option', { value: '', text: 'All' } ) );
		apiFetch( { path: '/aimw/v1/terms?post_type=' + encodeURIComponent( state.postType ) } ).then( function ( terms ) {
			ui.termSel.disabled = ! terms.length;
			terms.forEach( function ( t ) {
				ui.termSel.appendChild( h( 'option', { value: String( t.id ), text: t.name + ' (' + t.count + ')' } ) );
			} );
		} );
	}

	function load() {
		ui.tbody.textContent = '';
		ui.tbody.appendChild( h( 'tr', {}, [ h( 'td', { colspan: 5, class: 'aimw-empty', text: 'Loading...' } ) ] ) );
		var q = [
			'post_type=' + encodeURIComponent( state.postType ),
			'missing=' + state.missing,
			'page=' + state.page,
			'per_page=' + state.perPage,
		];
		if ( state.term ) q.push( 'term=' + state.term );
		if ( state.search ) q.push( 'search=' + encodeURIComponent( state.search ) );

		apiFetch( { path: '/aimw/v1/items?' + q.join( '&' ) } )
			.then( function ( r ) {
				state.items = r.items;
				state.total = r.total;
				state.pages = r.pages;
				r.items.forEach( function ( it ) {
					var prev = state.rows[ it.id ];
					state.rows[ it.id ] = {
						item: it,
						keyword: prev ? prev.keyword : ( it.current.focus_keyword || '' ).split( ',' )[ 0 ].trim(),
						keywordUser: prev ? prev.keywordUser : false,
						draft: prev ? prev.draft : null,
						status: prev ? prev.status : '',
						msg: prev ? prev.msg : '',
						selected: prev ? prev.selected : false,
					};
				} );
				renderRows();
				renderPager();
			} )
			.catch( function ( e ) {
				ui.tbody.textContent = '';
				ui.tbody.appendChild( h( 'tr', {}, [ h( 'td', { colspan: 5, class: 'aimw-empty is-bad', text: errText( e ) } ) ] ) );
			} );
	}

	function loadBatches() {
		apiFetch( { path: '/aimw/v1/batches' } ).then( function ( list ) {
			ui.batchWrap.textContent = '';
			if ( ! list.length ) return;
			var sel = h( 'select', { 'aria-label': 'Recent saves' } );
			list.forEach( function ( b ) {
				var d = new Date( b.time * 1000 );
				sel.appendChild( h( 'option', { value: b.id, text: d.toLocaleString() + ' · ' + b.count + ( b.count === 1 ? ' item' : ' items' ) } ) );
			} );
			ui.batchWrap.appendChild( h( 'span', { class: 'aimw-batch-label', text: 'Undo a save:' } ) );
			ui.batchWrap.appendChild( sel );
			ui.batchWrap.appendChild(
				h( 'button', { class: 'button button-link-delete', text: 'Undo batch', onclick: function () {
					var id = sel.value;
					this.disabled = true;
					apiFetch( { path: '/aimw/v1/undo', method: 'POST', data: { batch: id } } ).then( function ( r ) {
						setProgressText( 'Restored ' + r.restored + ' item(s) to their previous values.' );
						Object.keys( state.rows ).forEach( function ( k ) {
							state.rows[ k ].status = '';
							state.rows[ k ].draft = null;
						} );
						load();
						loadBatches();
					} );
				} } )
			);
		} );
	}

	function applyBulkKeyword() {
		var kw = ui.bulkKw.value.trim();
		var ids = selectedIds();
		if ( ! kw || ! ids.length ) {
			setProgressText( ! ids.length ? 'Select the items first, then apply the keyword.' : 'Type a keyword first.' );
			return;
		}
		ids.forEach( function ( id ) {
			state.rows[ id ].keyword = kw;
			state.rows[ id ].keywordUser = true;
		} );
		setProgressText( 'Keyword set on ' + ids.length + ' item' + ( ids.length === 1 ? '' : 's' ) + '. Click Generate to write titles with it.' );
		renderRows();
	}

	function keywordCount( kw ) {
		kw = ( kw || '' ).trim().toLowerCase();
		if ( ! kw ) return 0;
		return state.items.filter( function ( it ) {
			return ( state.rows[ it.id ].keyword || '' ).trim().toLowerCase() === kw;
		} ).length;
	}

	function setProgressText( t ) {
		ui.progressText.textContent = t;
	}

	/* ---------- rows ---------- */
	function counter( len, min, max ) {
		var cls = 'aimw-count';
		if ( len > max ) cls += ' is-over';
		else if ( len < min ) cls += ' is-short';
		else cls += ' is-good';
		return h( 'span', { class: cls, text: len + ' / ' + max } );
	}

	function serp( row ) {
		var it = row.item;
		var url = it.link.replace( /^https?:\/\//, '' ).replace( /\/$/, '' ).split( '/' ).join( ' › ' );
		return h( 'div', { class: 'aimw-serp', 'aria-label': 'Search result preview' }, [
			h( 'div', { class: 'aimw-serp-url', text: url } ),
			h( 'div', { class: 'aimw-serp-title', text: row.draft.title + C.suffix } ),
			h( 'div', { class: 'aimw-serp-desc', text: row.draft.description } ),
		] );
	}

	function renderRows() {
		ui.tbody.textContent = '';
		if ( ! state.items.length ) {
			ui.tbody.appendChild(
				h( 'tr', {}, [
					h( 'td', { colspan: 5, class: 'aimw-empty', text: state.missing === 'all' ? 'No items found.' : 'Nothing missing here. Every item already has an SEO title and description.' } ),
				] )
			);
			updateButtons();
			return;
		}
		state.items.forEach( function ( it ) {
			ui.tbody.appendChild( renderRow( state.rows[ it.id ] ) );
		} );
		ui.selAll.checked = state.items.every( function ( it ) {
			return state.rows[ it.id ].selected;
		} );
		updateButtons();
	}

	function renderRow( row ) {
		var it = row.item;
		var tr = h( 'tr', { class: 'aimw-row' + ( row.selected ? ' is-selected' : '' ), 'data-id': it.id } );

		var cb = h( 'input', { type: 'checkbox', checked: row.selected, 'aria-label': 'Select ' + it.title, onchange: function () {
			row.selected = this.checked;
			tr.classList.toggle( 'is-selected', this.checked );
			updateButtons();
		} } );
		tr.appendChild( h( 'th', { class: 'check-column', scope: 'row' }, [ cb ] ) );

		// Post.
		tr.appendChild(
			h( 'td', { class: 'aimw-col-post' }, [
				h( 'strong', { text: it.title || '(no title)' } ),
				it.status !== 'publish' ? h( 'span', { class: 'aimw-badge', text: it.status } ) : null,
				h( 'label', { class: 'aimw-target' }, [
					h( 'span', { text: 'Target keyword' } ),
					h( 'input', { type: 'text', value: row.keyword, placeholder: 'optional, AI picks one if empty', disabled: state.running, oninput: function () {
						row.keyword = this.value;
						row.keywordUser = true;
					} } ),
				] ),
				keywordCount( row.keyword ) > 1 ? h( 'div', { class: 'aimw-dupe', text: 'Same keyword on ' + keywordCount( row.keyword ) + ' items here. Each one still gets its own title and description.' } ) : null,
				h( 'div', { class: 'aimw-links' }, [
					h( 'a', { href: it.edit, text: 'Edit' } ),
					' · ',
					h( 'a', { href: it.link, target: '_blank', rel: 'noopener', text: 'View' } ),
				] ),
			] )
		);

		// Current.
		var cur = it.current;
		tr.appendChild(
			h( 'td', { class: 'aimw-col-current' }, [
				h( 'div', { class: 'aimw-cur-title' + ( cur.title ? '' : ' is-empty' ), text: cur.title ? it.current_title : 'No custom title (' + C.seoLabel + ' default)' } ),
				h( 'div', { class: 'aimw-cur-desc' + ( cur.description ? '' : ' is-empty' ), text: cur.description || 'No meta description' } ),
				cur.focus_keyword ? h( 'div', { class: 'aimw-cur-kw', text: 'Keyword: ' + cur.focus_keyword } ) : null,
			] )
		);

		// New.
		var newTd = h( 'td', { class: 'aimw-col-new' } );
		if ( row.draft ) {
			var tCount = counter( ( row.draft.title + C.suffix ).length, 30, C.titleMax );
			var dCount = counter( row.draft.description.length, C.descMin, C.descMax );
			var preview = serp( row );
			var title = h( 'input', { type: 'text', class: 'aimw-in-title', value: row.draft.title, 'aria-label': 'New SEO title', oninput: function () {
				row.draft.title = this.value;
				tCount.replaceWith( ( tCount = counter( ( this.value + C.suffix ).length, 30, C.titleMax ) ) );
				preview.replaceWith( ( preview = serp( row ) ) );
			} } );
			var desc = h( 'textarea', { rows: 3, class: 'aimw-in-desc', 'aria-label': 'New meta description', oninput: function () {
				row.draft.description = this.value;
				dCount.replaceWith( ( dCount = counter( this.value.length, C.descMin, C.descMax ) ) );
				preview.replaceWith( ( preview = serp( row ) ) );
			} } );
			desc.value = row.draft.description;
			var kw = h( 'input', { type: 'text', class: 'aimw-in-kw', value: row.draft.focus_keyword || '', placeholder: 'focus keyword', 'aria-label': 'Focus keyword', oninput: function () {
				row.draft.focus_keyword = this.value;
				row.keywordUser = true;
			} } );

			newTd.appendChild( h( 'div', { class: 'aimw-in-row' }, [ title, C.suffix ? h( 'span', { class: 'aimw-suffix', text: C.suffix.trim() } ) : null, tCount ] ) );
			newTd.appendChild( h( 'div', { class: 'aimw-in-row' }, [ desc, dCount ] ) );
			newTd.appendChild( h( 'div', { class: 'aimw-in-row aimw-kw-row' }, [ kw, h( 'span', { class: 'aimw-hint', text: ! C.seoHasKw ? C.seoLabel + ' has no keyword field, used for writing only' : row.keywordUser ? 'Your keyword, will be saved' : ( cur.focus_keyword ? 'Existing keyword is kept' : 'AI suggestion, saved if the field is empty' ) } ) ] ) );
			newTd.appendChild( preview );
			( row.draft.warnings || [] ).forEach( function ( w ) {
				newTd.appendChild( h( 'div', { class: 'aimw-warn', text: w } ) );
			} );
		} else {
			newTd.appendChild( h( 'span', { class: 'aimw-placeholder', text: 'Not generated yet' } ) );
		}
		tr.appendChild( newTd );

		// Status.
		var st = h( 'td', { class: 'aimw-col-status' } );
		var labels = { working: 'Generating...', draft: 'Ready to review', saved: 'Saved', error: 'Error', undone: 'Restored' };
		if ( row.status ) {
			st.appendChild( h( 'span', { class: 'aimw-status is-' + row.status, text: labels[ row.status ] || row.status } ) );
		}
		if ( row.msg ) st.appendChild( h( 'div', { class: 'aimw-msg', text: row.msg } ) );
		var acts = h( 'div', { class: 'aimw-row-actions' } );
		acts.appendChild(
			h( 'button', { class: 'button button-small', text: row.draft ? 'Regenerate' : 'Generate', disabled: state.running, onclick: function () {
				runQueue( [ it.id ] );
			} } )
		);
		if ( it.has_history ) {
			acts.appendChild(
				h( 'button', { class: 'button button-small button-link-delete', text: 'Undo last save', disabled: state.running, onclick: function () {
					undoOne( it.id );
				} } )
			);
		}
		st.appendChild( acts );
		tr.appendChild( st );
		return tr;
	}

	function refreshRow( id ) {
		var old = ui.tbody.querySelector( 'tr[data-id="' + id + '"]' );
		if ( old && state.rows[ id ] ) old.replaceWith( renderRow( state.rows[ id ] ) );
		updateButtons();
	}

	function selectedIds() {
		return state.items
			.filter( function ( it ) {
				return state.rows[ it.id ].selected;
			} )
			.map( function ( it ) {
				return it.id;
			} );
	}

	function updateButtons() {
		var ids = selectedIds();
		var drafts = ids.filter( function ( id ) {
			return state.rows[ id ].draft && state.rows[ id ].status === 'draft';
		} );
		ui.genBtn.textContent = ids.length ? 'Generate for ' + ids.length + ' selected' : 'Generate (select items)';
		ui.genBtn.disabled = state.running || ! ids.length || ! C.hasKey;
		ui.saveBtn.textContent = drafts.length ? 'Save ' + drafts.length + ' to ' + C.seoLabel : 'Save to ' + C.seoLabel;
		ui.saveBtn.disabled = state.running || ! drafts.length;
		ui.stopBtn.hidden = ! state.running;
	}

	function renderPager() {
		ui.pager.textContent = '';
		var from = state.total ? ( state.page - 1 ) * state.perPage + 1 : 0;
		var to = Math.min( state.total, state.page * state.perPage );
		ui.pager.appendChild( h( 'span', { text: state.total + ' item' + ( state.total === 1 ? '' : 's' ) + ( state.total ? ', showing ' + from + ' to ' + to : '' ) } ) );
		if ( state.pages > 1 ) {
			ui.pager.appendChild( h( 'button', { class: 'button', text: '‹ Prev', disabled: state.page <= 1 || state.running, onclick: function () {
				state.page--;
				load();
			} } ) );
			ui.pager.appendChild( h( 'span', { text: 'Page ' + state.page + ' of ' + state.pages } ) );
			ui.pager.appendChild( h( 'button', { class: 'button', text: 'Next ›', disabled: state.page >= state.pages || state.running, onclick: function () {
				state.page++;
				load();
			} } ) );
		}
		var per = h( 'select', { 'aria-label': 'Items per page', onchange: function () {
			state.perPage = parseInt( this.value, 10 );
			state.page = 1;
			load();
		} } );
		[ 20, 50, 100 ].forEach( function ( n ) {
			per.appendChild( h( 'option', { value: String( n ), text: n + ' per page' } ) );
		} );
		per.value = String( state.perPage );
		ui.pager.appendChild( per );
	}

	/* ---------- actions ---------- */
	function setProgress( done, total ) {
		ui.progress.hidden = false;
		ui.progress.firstChild.style.width = Math.round( ( done / total ) * 100 ) + '%';
	}

	function generateSelected() {
		// A keyword typed in the bulk bar but not applied yet still counts.
		if ( ui.bulkKw && ui.bulkKw.value.trim() && selectedIds().length ) {
			applyBulkKeyword();
		}
		runQueue( selectedIds() );
	}

	async function runQueue( ids ) {
		if ( state.running || ! ids.length ) return;
		state.running = true;
		state.stop = false;
		renderRows();
		var ok = 0;
		var failed = 0;
		var started = Date.now();

		for ( var i = 0; i < ids.length; i++ ) {
			if ( state.stop ) break;
			var id = ids[ i ];
			var row = state.rows[ id ];
			row.status = 'working';
			row.msg = '';
			refreshRow( id );
			setProgress( i, ids.length );
			setProgressText( 'Generating ' + ( i + 1 ) + ' of ' + ids.length + '...' );

			var attempt = 0;
			while ( true ) {
				try {
					var r = await apiFetch( { path: '/aimw/v1/generate', method: 'POST', data: { id: id, keyword: row.keywordUser || row.keyword ? row.keyword : '' } } );
					row.draft = {
						title: r.title,
						description: r.description,
						focus_keyword: r.focus_keyword,
						warnings: r.warnings,
						provider: r.provider,
						model: r.model,
					};
					row.status = 'draft';
					row.selected = true;
					ok++;
					break;
				} catch ( e ) {
					if ( e && e.code === 'aimw_rate_limit' && attempt === 0 && ! state.stop ) {
						attempt++;
						row.msg = 'Rate limit hit. Waiting 20 s and retrying...';
						refreshRow( id );
						await sleep( 20000 );
						continue;
					}
					row.status = 'error';
					row.msg = errText( e );
					failed++;
					break;
				}
			}
			if ( row.status !== 'error' ) row.msg = '';
			refreshRow( id );
			if ( i < ids.length - 1 && C.delayMs && ! state.stop ) await sleep( C.delayMs );
		}

		setProgress( 1, 1 );
		var secs = ( ( Date.now() - started ) / 1000 ).toFixed( 1 );
		setProgressText(
			( state.stop ? 'Stopped. ' : '' ) +
				ok + ' generated' + ( failed ? ', ' + failed + ' failed' : '' ) + ' in ' + secs + ' s. Review, then save.'
		);
		state.running = false;
		renderRows();
		renderPager();
	}

	function saveSelected() {
		var rows = selectedIds()
			.map( function ( id ) {
				return state.rows[ id ];
			} )
			.filter( function ( r ) {
				return r.draft && r.status === 'draft';
			} );
		if ( ! rows.length ) return;
		var batch = 'b' + Date.now().toString( 36 );
		ui.saveBtn.disabled = true;
		setProgressText( 'Saving ' + rows.length + '...' );

		apiFetch( {
			path: '/aimw/v1/save',
			method: 'POST',
			data: {
				batch: batch,
				items: rows.map( function ( r ) {
					return {
						id: r.item.id,
						title: r.draft.title,
						description: r.draft.description,
						focus_keyword: r.draft.focus_keyword,
						keyword_user: !! r.keywordUser,
						provider: r.draft.provider,
						model: r.draft.model,
					};
				} ),
			},
		} )
			.then( function ( res ) {
				res.saved.forEach( function ( s ) {
					var row = state.rows[ s.id ];
					row.item.current = s.current;
					row.item.current_title = s.current_title || row.item.current_title;
					row.item.has_history = true;
					row.status = 'saved';
					row.selected = false;
					row.draft = null;
				} );
				setProgressText( 'Saved ' + res.saved.length + ' to ' + C.seoLabel + '.' + ( res.failed.length ? ' ' + res.failed.length + ' could not be saved.' : '' ) + ' You can undo this save below.' );
				renderRows();
				loadBatches();
			} )
			.catch( function ( e ) {
				setProgressText( errText( e ) );
				updateButtons();
			} );
	}

	function undoOne( id ) {
		var row = state.rows[ id ];
		apiFetch( { path: '/aimw/v1/undo', method: 'POST', data: { id: id } } )
			.then( function ( r ) {
				row.item.current = r.current;
				row.item.current_title = r.current_title;
				row.item.has_history = r.has_history;
				row.status = 'undone';
				row.msg = '';
				refreshRow( id );
			} )
			.catch( function ( e ) {
				row.msg = errText( e );
				refreshRow( id );
			} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		if ( ! apiFetch ) return;
		if ( C.page === 'settings' ) initSettings();
		else initBulk();
	} );
} )();
