/* The product editor: tabs, options, the variants table, the gallery and digital files.
   Everything typed lives in ordinary form fields, so saving is the normal WordPress save. */
( function ( $ ) {
	'use strict';

	var cfg = window.fwShopAdmin || { i18n: {} }, t = cfg.i18n;

	function esc( s ) {
		return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}
	// The same key the server makes: lower case, names in order.
	function keyOf( attrs ) {
		return Object.keys( attrs ).map( function ( k ) {
			return k.trim().toLowerCase() + '=' + String( attrs[ k ] ).trim().toLowerCase();
		} ).sort().join( '|' );
	}
	function splitValues( text ) {
		var seen = {}, out = [];
		String( text ).split( /[,\n]/ ).forEach( function ( v ) {
			v = v.trim();
			if ( v && ! seen[ v.toLowerCase() ] ) { seen[ v.toLowerCase() ] = 1; out.push( v ); }
		} );
		return out;
	}

	$( function () {
		var $ed = $( '.fw-shop-editor' );
		if ( ! $ed.length ) { return; }
		var state = $ed.data( 'state' ) || {};
		state.options  = state.options || [];
		state.variants = state.variants || [];
		state.gallery  = state.gallery || [];
		state.files    = state.files || [];

		/* ---------------------------------------------------------------- Tabs */
		var $tabs = $ed.find( '[role="tab"]' );
		function openTab( $tab, focus ) {
			$tabs.attr( { 'aria-selected': 'false', tabindex: '-1' } );
			$tab.attr( 'aria-selected', 'true' ).removeAttr( 'tabindex' );
			$ed.find( '.fw-shop-tabpanel' ).prop( 'hidden', true );
			$( '#' + $tab.attr( 'aria-controls' ) ).prop( 'hidden', false );
			if ( focus ) { $tab.trigger( 'focus' ); }
			try { window.sessionStorage.setItem( 'fwShopTab', $tab.data( 'tab' ) ); } catch ( e ) {}
		}
		$tabs.on( 'click', function () { openTab( $( this ) ); } ).on( 'keydown', function ( e ) {
			var i = $tabs.index( this );
			if ( e.key === 'ArrowRight' ) { openTab( $tabs.eq( ( i + 1 ) % $tabs.length ), true ); e.preventDefault(); }
			if ( e.key === 'ArrowLeft' ) { openTab( $tabs.eq( ( i - 1 + $tabs.length ) % $tabs.length ), true ); e.preventDefault(); }
		} );
		try {
			var last = window.sessionStorage.getItem( 'fwShopTab' );
			if ( last && $tabs.filter( '[data-tab="' + last + '"]' ).length ) { openTab( $tabs.filter( '[data-tab="' + last + '"]' ) ); }
		} catch ( e ) {}

		/* ---------------------------------------------------------------- Options */
		var $options = $ed.find( '[data-options]' );

		function renderOptions() {
			$options.empty();
			state.options.forEach( function ( o, i ) {
				var n = 'fw_shop[options][' + i + ']';
				var $row = $( '<div class="fw-shop-option-row"></div>' );
				$row.append( '<input type="text" class="fw-shop-opt-name" name="' + n + '[name]" value="' + esc( o.name ) + '" placeholder="' + esc( t.optionName ) + '" aria-label="' + esc( t.optionName ) + '">' );
				$row.append( '<input type="text" class="fw-shop-opt-values" name="' + n + '[values]" value="' + esc( ( o.values || [] ).join( ', ' ) ) + '" placeholder="' + esc( t.optionVals ) + '" aria-label="' + esc( t.optionVals ) + '">' );
				var $style = $( '<select name="' + n + '[style]"></select>' );
				[ [ 'buttons', t.buttons ], [ 'swatch', t.swatch ], [ 'select', t.select ] ].forEach( function ( s ) {
					$style.append( '<option value="' + s[0] + '"' + ( o.style === s[0] ? ' selected' : '' ) + '>' + esc( s[1] ) + '</option>' );
				} );
				$row.append( $style );
				$row.append( '<button type="button" class="button-link button-link-delete" data-remove-option>' + esc( t.removeOpt ) + '</button>' );
				$row.append( '<div class="fw-shop-opt-colors"></div>' );
				$row.data( 'index', i );
				$options.append( $row );
				drawColors( $row, o, i );
			} );
			$ed.find( '[data-add-option]' ).prop( 'disabled', state.options.length >= 3 );
		}
		// The colour pickers of one option: redrawn alone, so the field being typed in keeps its place.
		function drawColors( $row, o, i ) {
			var $colors = $row.find( '.fw-shop-opt-colors' ).empty();
			if ( o.style !== 'swatch' ) { return; }
			( o.values || [] ).forEach( function ( v ) {
				var c = ( o.colors || {} )[ v ] || '#cccccc';
				$colors.append( '<label><input type="color" name="fw_shop[options][' + i + '][colors][' + esc( v ) + ']" value="' + esc( c ) + '" aria-label="' + esc( t.colourOf.replace( '%s', v ) ) + '"> ' + esc( v ) + '</label>' );
			} );
		}
		function readOptions() {
			$options.children().each( function () {
				var o = state.options[ $( this ).data( 'index' ) ], colors = {};
				o.name   = $( this ).find( '.fw-shop-opt-name' ).val().trim();
				o.values = splitValues( $( this ).find( '.fw-shop-opt-values' ).val() );
				o.style  = $( this ).find( 'select' ).val();
				$( this ).find( 'input[type="color"]' ).each( function () {
					var m = /\[colors\]\[(.*)\]$/.exec( this.name );
					if ( m ) { colors[ $( '<i>' ).html( m[1] ).text() ] = this.value; }
				} );
				o.colors = $.extend( {}, o.colors || {}, colors );
			} );
		}
		$ed.on( 'click', '[data-add-option]', function () {
			readOptions();
			if ( state.options.length < 3 ) { state.options.push( { name: '', values: [], style: 'buttons', colors: {} } ); }
			renderOptions();
			$options.find( '.fw-shop-opt-name' ).last().trigger( 'focus' );
		} );
		$options.on( 'click', '[data-remove-option]', function () {
			readOptions();
			state.options.splice( $( this ).closest( '.fw-shop-option-row' ).data( 'index' ), 1 );
			renderOptions();
			rebuildVariants();
		} );
		$options.on( 'change', 'input[type="text"], select', function () {
			var $row = $( this ).closest( '.fw-shop-option-row' ), i = $row.data( 'index' );
			readOptions();
			drawColors( $row, state.options[ i ], i );
			rebuildVariants();
		} );

		/* ---------------------------------------------------------------- Variants */
		var $table = $ed.find( '[data-variants]' );

		function combos() {
			var out = [ {} ];
			state.options.forEach( function ( o ) {
				if ( ! o.name || ! ( o.values || [] ).length ) { return; }
				var next = [];
				out.forEach( function ( c ) {
					o.values.forEach( function ( v ) {
						var n = $.extend( {}, c );
						n[ o.name ] = v;
						next.push( n );
					} );
				} );
				out = next;
			} );
			return out;
		}
		function readVariants() {
			$table.find( 'tbody tr' ).each( function () {
				var v = state.variants[ $( this ).data( 'index' ) ];
				if ( ! v ) { return; }
				v.price      = $( this ).find( '[data-f="price"]' ).val();
				v.sale_price = $( this ).find( '[data-f="sale_price"]' ).val();
				v.sku        = $( this ).find( '[data-f="sku"]' ).val();
				v.stock_now  = $( this ).find( '[data-f="stock"]' ).val();
				v.enabled    = $( this ).find( '[data-f="enabled"]' ).prop( 'checked' );
			} );
		}
		// Keep the rows whose combination still exists, add the new ones, drop the rest.
		function rebuildVariants() {
			readVariants();
			var list = combos();
			if ( list.length > 200 ) { window.alert( t.tooMany ); return; }
			var have = {}, first = state.variants[0];
			state.variants.forEach( function ( v ) { have[ keyOf( v.attrs || {} ) ] = v; } );
			state.variants = list.map( function ( attrs ) {
				var v = have[ keyOf( attrs ) ];
				if ( v ) { v.attrs = attrs; return v; }
				// A new variant starts from the first one's price.
				return { id: 0, attrs: attrs, sku: '', price: first ? first.price : '', sale_price: '', stock: 0, stock_now: '', image_id: 0, image: '', enabled: true };
			} );
			renderVariants();
		}
		function renderVariants() {
			var counted = $ed.find( '[data-manage-stock]' ).prop( 'checked' );
			var many = state.variants.length > 1 || Object.keys( ( state.variants[0] || {} ).attrs || {} ).length > 0;
			var html = '<thead><tr><th>' + esc( t.variant ) + '</th><th>' + esc( t.price ) + '</th><th>' + esc( t.sale ) + '</th><th>' + esc( t.sku ) + '</th><th>' + esc( t.stock ) + '</th><th>' + esc( t.picture ) + '</th><th>' + esc( t.sell ) + '</th></tr></thead><tbody>';
			state.variants.forEach( function ( v, i ) {
				var n = 'fw_shop[variants][' + i + ']';
				var label = Object.keys( v.attrs || {} ).map( function ( k ) { return v.attrs[ k ]; } ).join( ' / ' ) || t.one;
				var stock = v.stock_now != null && v.stock_now !== '' ? v.stock_now : ( v.stock != null ? v.stock : '' );
				html += '<tr data-index="' + i + '">';
				html += '<th scope="row">' + esc( label ) + '<input type="hidden" name="' + n + '[id]" value="' + esc( v.id || 0 ) + '"><input type="hidden" name="' + n + '[attrs]" value="' + esc( JSON.stringify( v.attrs || {} ) ) + '"><input type="hidden" name="' + n + '[stock_was]" value="' + esc( v.id ? v.stock : '' ) + '"></th>';
				html += '<td><input type="text" inputmode="decimal" size="7" data-f="price" name="' + n + '[price]" value="' + esc( v.price ) + '" aria-label="' + esc( t.price + ' ' + label ) + '"></td>';
				html += '<td><input type="text" inputmode="decimal" size="7" data-f="sale_price" name="' + n + '[sale_price]" value="' + esc( v.sale_price ) + '" aria-label="' + esc( t.sale + ' ' + label ) + '"></td>';
				html += '<td><input type="text" size="12" data-f="sku" name="' + n + '[sku]" value="' + esc( v.sku ) + '" aria-label="' + esc( t.sku + ' ' + label ) + '"></td>';
				html += '<td><input type="number" step="1" size="5" class="small-text" data-f="stock" name="' + n + '[stock]" value="' + esc( stock ) + '"' + ( counted ? '' : ' disabled' ) + ' aria-label="' + esc( t.stock + ' ' + label ) + '"></td>';
				html += '<td class="fw-shop-vimg"><input type="hidden" name="' + n + '[image_id]" value="' + esc( v.image_id || 0 ) + '">' + ( v.image ? '<img src="' + esc( v.image ) + '" alt="">' : '' ) + '<button type="button" class="button-link" data-pick-image>' + esc( v.image ? t.remove : t.choose ) + '</button></td>';
				html += '<td><input type="checkbox" data-f="enabled" name="' + n + '[enabled]" value="1"' + ( v.enabled ? ' checked' : '' ) + ' aria-label="' + esc( t.sell + ' ' + label ) + '"></td>';
				html += '</tr>';
			} );
			$table.html( html + '</tbody>' );
			$ed.find( '[data-bulk]' ).prop( 'hidden', ! many || state.variants.length < 2 );
		}
		$table.on( 'click', '[data-pick-image]', function () {
			var i = $( this ).closest( 'tr' ).data( 'index' ), v = state.variants[ i ];
			readVariants();
			if ( v.image ) { v.image = ''; v.image_id = 0; renderVariants(); return; }
			var frame = wp.media( { title: t.choose, button: { text: t.use }, library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first().toJSON();
				v.image_id = a.id;
				v.image    = ( a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url );
				renderVariants();
			} );
			frame.open();
		} );
		$ed.on( 'change', '[data-manage-stock]', function () { readVariants(); renderVariants(); } );
		$ed.on( 'click', '[data-bulk-apply]', function () {
			var price = $ed.find( '[data-bulk-price]' ).val();
			if ( price === '' ) { return; }
			readVariants();
			state.variants.forEach( function ( v ) { v.price = price; } );
			renderVariants();
		} );

		/* ---------------------------------------------------------------- Gallery */
		var $gallery = $ed.find( '[data-gallery]' );
		function renderGallery() {
			$gallery.empty();
			state.gallery.forEach( function ( g, i ) {
				$gallery.append( '<li data-id="' + esc( g.id ) + '"><img src="' + esc( g.url ) + '" alt=""><button type="button" class="button-link button-link-delete" data-remove-picture="' + i + '">' + esc( t.remove ) + '</button></li>' );
			} );
			$ed.find( '[data-gallery-ids]' ).val( state.gallery.map( function ( g ) { return g.id; } ).join( ',' ) );
		}
		$ed.on( 'click', '[data-add-gallery]', function () {
			var frame = wp.media( { title: t.gallery, button: { text: t.add }, library: { type: 'image' }, multiple: true } );
			frame.on( 'select', function () {
				frame.state().get( 'selection' ).each( function ( m ) {
					var a = m.toJSON();
					if ( ! state.gallery.some( function ( g ) { return String( g.id ) === String( a.id ); } ) ) {
						state.gallery.push( { id: a.id, url: ( a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url ) } );
					}
				} );
				renderGallery();
			} );
			frame.open();
		} );
		$gallery.on( 'click', '[data-remove-picture]', function () {
			state.gallery.splice( $( this ).data( 'remove-picture' ), 1 );
			renderGallery();
		} );
		if ( $.fn.sortable ) {
			$gallery.sortable( { update: function () {
				var order = $gallery.children().map( function () { return String( $( this ).data( 'id' ) ); } ).get();
				state.gallery.sort( function ( a, b ) { return order.indexOf( String( a.id ) ) - order.indexOf( String( b.id ) ); } );
				renderGallery();
			} } );
		}

		/* ---------------------------------------------------------------- Files */
		var $files = $ed.find( '[data-files]' ), $status = $ed.find( '[data-upload-status]' );
		function readFiles() {
			$files.children().each( function ( i ) {
				var f = state.files[ i ];
				if ( ! f ) { return; }
				f.name = $( this ).find( '[data-f="name"]' ).val();
				if ( ! f.path ) { f.url = $( this ).find( '[data-f="url"]' ).val(); }
			} );
		}
		function renderFiles() {
			$files.empty();
			state.files.forEach( function ( f, i ) {
				var n = 'fw_shop[files][' + i + ']';
				var html = '<li><input type="hidden" name="' + n + '[key]" value="' + esc( f.key || '' ) + '"><input type="hidden" name="' + n + '[path]" value="' + esc( f.path || '' ) + '">';
				html += '<input type="text" class="regular-text" data-f="name" name="' + n + '[name]" value="' + esc( f.name || '' ) + '" placeholder="' + esc( t.fileName ) + '" aria-label="' + esc( t.fileName ) + '"> ';
				html += f.path
					? '<input type="hidden" name="' + n + '[url]" value=""><span class="description">' + esc( t.stored ) + '</span> '
					: '<input type="url" class="regular-text" data-f="url" name="' + n + '[url]" value="' + esc( f.url || '' ) + '" placeholder="' + esc( t.fileUrl ) + '" aria-label="' + esc( t.fileUrl ) + '"> ';
				html += '<button type="button" class="button-link button-link-delete" data-remove-file="' + i + '">' + esc( t.remove ) + '</button></li>';
				$files.append( html );
			} );
		}
		$ed.on( 'click', '[data-add-url]', function () {
			readFiles();
			state.files.push( { key: '', name: '', path: '', url: '' } );
			renderFiles();
			$files.find( '[data-f="name"]' ).last().trigger( 'focus' );
		} );
		$files.on( 'click', '[data-remove-file]', function () {
			readFiles();
			state.files.splice( $( this ).data( 'remove-file' ), 1 );
			renderFiles();
		} );
		$ed.on( 'change', '[data-upload-file]', function () {
			var input = this, file = input.files && input.files[0];
			if ( ! file ) { return; }
			var body = new FormData();
			body.append( 'action', 'fw_shop_upload_file' );
			body.append( 'nonce', cfg.nonce );
			body.append( 'file', file );
			$status.text( t.uploading );
			$.ajax( { url: cfg.ajax, method: 'POST', data: body, processData: false, contentType: false } )
				.done( function ( r ) {
					if ( r && r.success ) {
						readFiles();
						state.files.push( r.data );
						renderFiles();
						$status.text( '' );
					} else {
						$status.text( ( r && r.data && r.data.message ) || t.uploadFail );
					}
				} )
				.fail( function () { $status.text( t.uploadFail ); } )
				.always( function () { input.value = ''; } );
		} );


		/* ---------------------------------------------------------------- Add-ons */
		// Groups of extras. The whole list is kept as JSON in one hidden field; the server cleans it.
		var $addons = $ed.find( '[data-addons]' ), $addonsJson = $ed.find( '[data-addons-json]' );
		state.addons = state.addons || [];
		state.stock  = state.stock || [];
		function num( v ) { return Math.max( 0, parseInt( v, 10 ) || 0 ); }
		function writeAddons() {
			$addonsJson.val( JSON.stringify( state.addons.map( function ( g ) {
				return { key: g.key || '', name: g.name || '', min: num( g.min ), max: num( g.max ), free: num( g.free ), repeat: g.repeat ? 1 : 0, choices: ( g.choices || [] ).map( function ( c ) {
					return { key: c.key || '', label: c.label || '', price: c.price || '', image_id: num( c.image_id ), heap_id: num( c.heap_id ), variant_id: num( c.variant_id ), off: c.off ? 1 : 0 };
				} ) };
			} ) ) );
		}
		// A picture cell: the photo ("image") or the optional see-through cut-out ("heap").
		function pic( c, which, empty ) {
			var url = c[ which ] || '', id = c[ which + '_id' ];
			return '<td><button type="button" class="button fw-shop-addon-pic" data-pick-addon-image="' + which + '"' + ( 'heap' === which ? ' aria-label="' + esc( t.cutout ) + '"' : '' ) + '>' + ( url ? '<img src="' + esc( url ) + '" alt="">' : esc( empty ) ) + '</button>' + ( id ? ' <button type="button" class="button-link" data-clear-addon-image="' + which + '">' + esc( t.remove ) + '</button>' : '' ) + '</td>';
		}
		function renderAddons() {
			$addons.empty();
			state.addons.forEach( function ( g, gi ) {
				var id = 'fw-shop-ag-' + gi, html = '<div class="fw-shop-addon-edit" data-g="' + gi + '">';
				html += '<div class="fw-shop-addon-edit__head">';
				html += '<input type="text" class="regular-text" data-gf="name" value="' + esc( g.name ) + '" placeholder="' + esc( t.groupName ) + '" aria-label="' + esc( t.groupName ) + '">';
				html += '<label>' + esc( t.min ) + ' <input type="number" min="0" class="small-text" data-gf="min" value="' + num( g.min ) + '"></label>';
				html += '<label>' + esc( t.max ) + ' <input type="number" min="0" class="small-text" data-gf="max" value="' + num( g.max ) + '"></label>';
				html += '<label>' + esc( t.free ) + ' <input type="number" min="0" class="small-text" data-gf="free" value="' + num( g.free ) + '"></label>';
				html += '<label><input type="checkbox" data-gf="repeat"' + ( g.repeat ? ' checked' : '' ) + '> ' + esc( t.repeat ) + '</label>';
				html += ( gi ? '<button type="button" class="button-link" data-group-up>' + esc( t.up ) + '</button>' : '' );
				html += '<button type="button" class="button-link button-link-delete" data-remove-group>' + esc( t.removeGroup ) + '</button></div>';
				html += '<div class="fw-shop-addon-choices-wrap"><table class="widefat fw-shop-addon-choices"><thead><tr><th scope="col">' + esc( t.choice ) + '</th><th scope="col">' + esc( t.extra ) + ' (' + esc( state.currency ) + ')</th><th scope="col">' + esc( t.picture ) + '</th><th scope="col">' + esc( t.cutout ) + '</th><th scope="col">' + esc( t.stockFrom ) + '</th><th scope="col">' + esc( t.offToday ) + '</th><th scope="col"><span class="screen-reader-text">' + esc( t.remove ) + '</span></th></tr></thead><tbody>';
				( g.choices || [] ).forEach( function ( c, ci ) {
					var sel = '<select data-cf="variant_id" aria-label="' + esc( t.stockFrom ) + '"><option value="0">' + esc( t.noStock ) + '</option>';
					state.stock.forEach( function ( v ) { sel += '<option value="' + v.id + '"' + ( String( v.id ) === String( c.variant_id ) ? ' selected' : '' ) + '>' + esc( v.label ) + '</option>'; } );
					sel += '</select>';
					html += '<tr data-c="' + ci + '"><td><input type="text" data-cf="label" value="' + esc( c.label ) + '" aria-label="' + esc( t.choice ) + '"></td>';
					html += '<td><input type="text" class="small-text" inputmode="decimal" data-cf="price" value="' + esc( c.price ) + '" placeholder="0" aria-label="' + esc( t.extra ) + '"></td>';
					html += pic( c, 'image', t.choose );
					html += pic( c, 'heap', t.cutoutNone );
					html += '<td>' + sel + '</td>';
					html += '<td><input type="checkbox" data-cf="off"' + ( c.off ? ' checked' : '' ) + ' aria-label="' + esc( t.offToday ) + '"></td>';
					html += '<td><button type="button" class="button-link button-link-delete" data-remove-choice>' + esc( t.remove ) + '</button></td></tr>';
				} );
				html += '</tbody></table></div><p><button type="button" class="button button-small" data-add-choice>' + esc( t.addChoice ) + '</button></p></div>';
				$addons.append( html );
			} );
			writeAddons();
		}
		function where( el ) {
			var $g = $( el ).closest( '[data-g]' ), $c = $( el ).closest( '[data-c]' );
			var g = state.addons[ $g.data( 'g' ) ];
			return { g: g, gi: $g.data( 'g' ), c: $c.length && g ? g.choices[ $c.data( 'c' ) ] : null, ci: $c.data( 'c' ) };
		}
		$addons.on( 'input change', '[data-gf], [data-cf]', function () {
			var w = where( this ), f = $( this ).data( 'gf' ) || $( this ).data( 'cf' ), obj = $( this ).data( 'gf' ) ? w.g : w.c;
			if ( ! obj ) { return; }
			obj[ f ] = this.type === 'checkbox' ? this.checked : this.value;
			writeAddons();
		} );
		$ed.on( 'click', '[data-add-group]', function () {
			state.addons.push( { name: '', min: 0, max: 0, free: 0, repeat: false, choices: [ { label: '', price: '' } ] } );
			renderAddons();
			$addons.find( '[data-gf="name"]' ).last().trigger( 'focus' );
		} );
		$addons.on( 'click', '[data-remove-group]', function () { state.addons.splice( where( this ).gi, 1 ); renderAddons(); } );
		$addons.on( 'click', '[data-group-up]', function () {
			var i = where( this ).gi, g = state.addons.splice( i, 1 )[0];
			state.addons.splice( i - 1, 0, g );
			renderAddons();
		} );
		$addons.on( 'click', '[data-add-choice]', function () {
			var w = where( this );
			w.g.choices = w.g.choices || [];
			w.g.choices.push( { label: '', price: '' } );
			renderAddons();
			$addons.find( '[data-g="' + w.gi + '"] [data-cf="label"]' ).last().trigger( 'focus' );
		} );
		$addons.on( 'click', '[data-remove-choice]', function () { var w = where( this ); w.g.choices.splice( w.ci, 1 ); renderAddons(); } );
		$addons.on( 'click', '[data-clear-addon-image]', function () { var w = where( this ), k = this.getAttribute( 'data-clear-addon-image' ) || 'image'; w.c[ k + '_id' ] = 0; w.c[ k ] = ''; renderAddons(); } );
		$addons.on( 'click', '[data-pick-addon-image]', function () {
			var w = where( this ), k = this.getAttribute( 'data-pick-addon-image' ) || 'image', frame = wp.media( { title: t.choose, button: { text: t.use }, library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first().toJSON();
				w.c[ k + '_id' ] = a.id;
				w.c[ k ] = a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url;
				renderAddons();
			} );
			frame.open();
		} );

		renderOptions();
		if ( ! state.variants.length ) { rebuildVariants(); } else { renderVariants(); }
		renderGallery();
		renderFiles();
		renderAddons();
	} );
}( jQuery ) );
