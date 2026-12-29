/* Shop: the product page's options, pictures and enquiry form. No prices are worked out here:
   each variant arrives with its finished price text and stock line. */
( function () {
	'use strict';

	function initProduct( root ) {
		if ( root.fwShopReady ) { return; }
		root.fwShopReady = true;
		var data;
		try { data = JSON.parse( root.getAttribute( 'data-fw-shop-product' ) || '{}' ); } catch ( e ) { data = {}; }
		var variants = data.variants || [];
		var main     = root.querySelector( '.fw-shop-gallery__main' );
		var mainImg  = main ? main.querySelector( 'img' ) : null;
		var thumbs   = root.querySelectorAll( '.fw-shop-gallery__thumbs button' );

		function show( btn ) {
			if ( ! mainImg || ! btn ) { return; }
			mainImg.src = btn.getAttribute( 'data-large' );
			mainImg.alt = btn.getAttribute( 'data-alt' ) || '';
			mainImg.removeAttribute( 'width' );
			mainImg.removeAttribute( 'height' );
			main.href = btn.getAttribute( 'data-full' );
			thumbs.forEach( function ( b ) { b === btn ? b.setAttribute( 'aria-current', 'true' ) : b.removeAttribute( 'aria-current' ); } );
		}
		thumbs.forEach( function ( b ) { b.addEventListener( 'click', function () { show( b ); } ); } );

		var inputs = root.querySelectorAll( '[data-fw-shop-option]' );
		if ( ! inputs.length ) { return; }

		function picked() {
			var out = {};
			inputs.forEach( function ( el ) {
				if ( el.tagName === 'SELECT' || el.checked ) { out[ el.getAttribute( 'data-fw-shop-option' ) ] = el.value; }
			} );
			return out;
		}
		function match( attrs ) {
			for ( var i = 0; i < variants.length; i++ ) {
				var v = variants[ i ], ok = true;
				for ( var k in v.attrs ) { if ( String( v.attrs[ k ] ) !== String( attrs[ k ] ) ) { ok = false; break; } }
				if ( ok && Object.keys( v.attrs ).length === Object.keys( attrs ).length ) { return v; }
			}
			return null;
		}
		// A value is unavailable when no variant has it together with the other choices.
		function mark( attrs ) {
			inputs.forEach( function ( el ) {
				if ( el.tagName === 'SELECT' ) { return; }
				var name = el.getAttribute( 'data-fw-shop-option' ), probe = {};
				for ( var k in attrs ) { probe[ k ] = attrs[ k ]; }
				probe[ name ] = el.value;
				var v = match( probe );
				( ! v || v.status === 'out' ) ? el.setAttribute( 'data-unavailable', '' ) : el.removeAttribute( 'data-unavailable' );
			} );
		}
		function update() {
			var attrs = picked(), v = match( attrs );
			var price = root.querySelector( '[data-fw-shop-price]' ), stock = root.querySelector( '[data-fw-shop-stock]' );
			var sku = root.querySelector( '[data-fw-shop-sku]' ), chosen = root.querySelector( '[data-fw-shop-chosen]' );
			var field = root.querySelector( 'input[name="variant"]' );
			mark( attrs );
			var buy = root.querySelector( '[data-fw-shop-buy] button[type="submit"]' );
			if ( buy ) {
				buy.fwVariantOff = ! v || v.status === 'out';
				buy.disabled     = buy.fwVariantOff || !! buy.fwAddonsOff;
				buy.textContent  = v && v.status === 'out' ? buy.getAttribute( 'data-out' ) : buy.getAttribute( 'data-label' );
			}
			if ( ! v ) {
				if ( stock ) { stock.textContent = ''; stock.className = 'fw-shop-summary__stock'; }
				if ( field ) { field.value = '0'; }
				return;
			}
			if ( price ) { price.innerHTML = v.price; }
			if ( stock ) { stock.textContent = v.stock; stock.className = 'fw-shop-summary__stock fw-shop-stock--' + v.status; }
			if ( sku ) { sku.textContent = v.sku; sku.parentNode.hidden = ! v.sku; }
			if ( field ) { field.value = v.id; field.dispatchEvent( new Event( 'fw-shop-variant', { bubbles: true } ) ); }
			if ( chosen ) { chosen.textContent = Object.keys( v.attrs ).map( function ( k ) { return v.attrs[ k ]; } ).join( ' / ' ); }
			if ( v.image ) {
				thumbs.forEach( function ( b ) { if ( String( b.getAttribute( 'data-id' ) ) === String( v.image ) ) { show( b ); } } );
			}
		}
		inputs.forEach( function ( el ) { el.addEventListener( 'change', update ); } );
		mark( picked() );
	}

	function initEnquiry( form ) {
		if ( form.fwShopReady ) { return; }
		form.fwShopReady = true;
		var dialog = form.closest( 'dialog' ), result = form.querySelector( '.fw-shop-enquiry__result' );
		function say( text, ok ) {
			result.textContent = text;
			result.className = 'fw-shop-enquiry__result ' + ( ok ? 'is-ok' : 'is-error' );
			result.focus();
		}
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var cfg = window.fwShop || {}, body = {}, btn = form.querySelector( 'button[type="submit"]' );
			if ( ! form.checkValidity() ) { form.reportValidity(); return; }
			new FormData( form ).forEach( function ( v, k ) { body[ k ] = v; } );
			btn.disabled = true;
			var label = btn.textContent;
			btn.textContent = cfg.sending || label;
			fetch( cfg.enquiry, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( body ), credentials: 'same-origin' } )
				.then( function ( r ) { return r.json().catch( function () { return {}; } ); } )
				.then( function ( j ) {
					btn.disabled = false;
					btn.textContent = label;
					if ( j && j.ok ) { form.classList.add( 'is-sent' ); say( j.message, true ); }
					else { say( ( j && j.message ) || cfg.failed, false ); }
				} )
				.catch( function () { btn.disabled = false; btn.textContent = label; say( cfg.failed, false ); } );
		} );
		if ( dialog ) {
			form.querySelectorAll( '[data-fw-shop-close]' ).forEach( function ( b ) { b.addEventListener( 'click', function () { dialog.close(); } ); } );
			// A click on the backdrop closes it.
			dialog.addEventListener( 'click', function ( e ) { if ( e.target === dialog ) { dialog.close(); } } );
		}
	}

	/* ---------------------------------------------------------------- Cart and checkout */

	var noncePromise;
	// Pages may be cached, so the key for the API is asked for when it is first needed.
	function nonce() {
		var cfg = window.fwShop || {};
		if ( ! noncePromise ) {
			noncePromise = fetch( cfg.ajax + '?action=fw_shop_nonce', { credentials: 'same-origin' } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( j ) { return ( j && j.nonce ) || ''; } )
				.catch( function () { return ''; } );
		}
		return noncePromise;
	}
	function api( path, body ) {
		var cfg = window.fwShop || {};
		return nonce().then( function ( n ) {
			var headers = { 'Content-Type': 'application/json' };
			if ( n ) { headers[ 'X-WP-Nonce' ] = n; }
			return fetch( cfg.api + path, { method: body ? 'POST' : 'GET', headers: headers, body: body ? JSON.stringify( body ) : undefined, credentials: 'same-origin' } );
		} ).then( function ( r ) { return r.json().catch( function () { return {}; } ); } );
	}
	function setCount( n ) {
		if ( typeof n === 'undefined' ) { return; }
		document.querySelectorAll( '[data-fw-shop-count]' ).forEach( function ( el ) { el.textContent = n; el.setAttribute( 'data-n', n ); } );
		document.dispatchEvent( new CustomEvent( 'fw-shop-cart-changed', { detail: { count: n } } ) );
	}
	// A form as an object; "address[city]" becomes { address: { city } }.
	function values( form ) {
		var out = {};
		new FormData( form ).forEach( function ( v, k ) {
			var m = /^(\w+)\[(\w+)\]$/.exec( k );
			if ( m ) { out[ m[ 1 ] ] = out[ m[ 1 ] ] || {}; out[ m[ 1 ] ][ m[ 2 ] ] = v; }
			else { out[ k ] = v; }
		} );
		return out;
	}


	/* ---------------------------------------------------------------- Add-ons */

	// The picker inside an "Add to cart" form: counts, limits, the live total and the button.
	// Prices are never worked out here: the total is asked for (cart/price).
	function initAddons( form ) {
		var box = form.querySelector( '[data-fw-shop-addons]' );
		if ( ! box ) { return null; }
		var groups = box.querySelectorAll( '.fw-shop-addon-group' );
		var total  = box.querySelector( '[data-fw-shop-addons-total]' );
		var btn    = form.querySelector( 'button[type="submit"]' );
		var asked  = 0, timer;
		function fmt( t, a, b ) { return String( t ).replace( '%1$d', a ).replace( '%2$d', b ).replace( '%d', a ).replace( '%s', a ); }
		function inputs( g ) { return g.querySelectorAll( 'input[data-choice]' ); }
		function count( g ) {
			var n = 0;
			inputs( g ).forEach( function ( i ) { n += g.getAttribute( 'data-type' ) === 'count' ? Math.max( 0, parseInt( i.value, 10 ) || 0 ) : ( i.checked ? 1 : 0 ); } );
			return n;
		}
		function picks() {
			var out = {};
			groups.forEach( function ( g ) {
				var key = g.getAttribute( 'data-group' ), mine = {}, any = false;
				inputs( g ).forEach( function ( i ) {
					var n = g.getAttribute( 'data-type' ) === 'count' ? Math.max( 0, parseInt( i.value, 10 ) || 0 ) : ( i.checked ? 1 : 0 );
					if ( n ) { mine[ i.getAttribute( 'data-choice' ) ] = n; any = true; }
				} );
				if ( any ) { out[ key ] = mine; }
			} );
			return out;
		}
		function complete() {
			var ok = true;
			groups.forEach( function ( g ) {
				var n = count( g ), min = +g.getAttribute( 'data-min' ), max = +g.getAttribute( 'data-max' );
				if ( n < min || ( max && n > max ) ) { ok = false; }
			} );
			return ok;
		}
		function quote() {
			if ( ! total ) { return; }
			clearTimeout( timer );
			if ( ! complete() ) { total.textContent = ''; return; }
			timer = setTimeout( function () {
				var v = values( form ), mine = ++asked;
				var variant = parseInt( v.variant, 10 ) || 0;
				if ( ! variant ) { total.textContent = ''; return; }
				api( 'cart/price', { variant: variant, qty: parseInt( v.qty, 10 ) || 1, addons: picks() } ).then( function ( j ) {
					if ( mine !== asked ) { return; }
					if ( j && j.ok ) { total.innerHTML = fmt( box.getAttribute( 'data-total' ), j.total_html ); total.classList.remove( 'is-error' ); }
					else { total.textContent = ( j && j.message ) || ''; total.classList.add( 'is-error' ); }
				} ).catch( function () {} );
			}, 200 );
		}
		function refresh() {
			groups.forEach( function ( g ) {
				var n = count( g ), max = +g.getAttribute( 'data-max' ), type = g.getAttribute( 'data-type' );
				var full = !! max && n >= max, label = g.querySelector( '[data-count]' );
				if ( label ) { label.textContent = type === 'radio' ? '' : ( max ? fmt( box.getAttribute( 'data-of' ), n, max ) : ( n ? fmt( box.getAttribute( 'data-some' ), n ) : '' ) ); }
				inputs( g ).forEach( function ( i ) {
					if ( i.closest( '.is-out' ) ) { return; }
					if ( type === 'checkbox' ) { i.disabled = full && ! i.checked; }
					if ( type === 'count' ) {
						var val = Math.max( 0, parseInt( i.value, 10 ) || 0 ), left = i.hasAttribute( 'data-left' ) ? +i.getAttribute( 'data-left' ) : Infinity;
						var wrap = i.closest( '.fw-shop-addon' );
						wrap.querySelector( '[data-step="1"]' ).disabled = full || val >= left;
						wrap.querySelector( '[data-step="-1"]' ).disabled = val <= 0;
						wrap.classList.toggle( 'is-picked', val > 0 );
					}
				} );
				var was = g.classList.contains( 'is-full' );
				g.classList.toggle( 'is-full', full );
				if ( full && ! was ) { g.dispatchEvent( new CustomEvent( 'fw-shop-addons-full', { bubbles: true, detail: { group: g.getAttribute( 'data-group' ), count: n } } ) ); }
			} );
			var ok = complete();
			box.classList.toggle( 'is-complete', ok );
			if ( btn ) {
				if ( typeof btn.fwVariantOff === 'undefined' ) { btn.fwVariantOff = btn.disabled; }
				btn.fwAddonsOff = ! ok;
				btn.disabled    = btn.fwVariantOff || ! ok;
			}
			quote();
		}
		box.addEventListener( 'click', function ( e ) {
			var b = e.target.closest ? e.target.closest( '[data-step]' ) : null;
			if ( ! b || b.disabled ) { return; }
			var i = b.parentNode.querySelector( 'input' );
			i.value = Math.max( 0, ( parseInt( i.value, 10 ) || 0 ) + parseInt( b.getAttribute( 'data-step' ), 10 ) );
			refresh();
		} );
		box.addEventListener( 'change', function ( e ) {
			var i = e.target, g = i.closest && i.closest( '.fw-shop-addon-group' );
			if ( g && g.getAttribute( 'data-type' ) === 'count' ) {
				// A number typed in: keep it within the group and what is left.
				var max = +g.getAttribute( 'data-max' ), left = i.hasAttribute( 'data-left' ) ? +i.getAttribute( 'data-left' ) : Infinity;
				var val = Math.max( 0, parseInt( i.value, 10 ) || 0 );
				i.value = 0;
				if ( max ) { val = Math.min( val, max - count( g ) ); }
				i.value = Math.min( val, left );
			}
			refresh();
		} );
		form.addEventListener( 'fw-shop-variant', quote );
		var qty = form.querySelector( '[name="qty"]' );
		if ( qty ) { qty.addEventListener( 'change', quote ); }
		refresh();
		return { picks: picks, complete: complete, need: box.getAttribute( 'data-need' ) };
	}

	function initBuy( form ) {
		if ( form.fwShopReady ) { return; }
		form.fwShopReady = true;
		var result = form.querySelector( '.fw-shop-buy__result' ), btn = form.querySelector( 'button[type="submit"]' );
		var addons = initAddons( form );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var cfg = window.fwShop || {}, v = values( form ), body = { variant: parseInt( v.variant, 10 ) || 0, qty: parseInt( v.qty, 10 ) || 1 };
			if ( addons ) {
				if ( ! addons.complete() ) { result.className = 'fw-shop-buy__result is-error'; result.textContent = addons.need; return; }
				body.addons = addons.picks();
			}
			btn.disabled = true;
			api( 'cart/add', body ).then( function ( j ) {
				btn.disabled = false;
				setCount( j.count );
				result.className = 'fw-shop-buy__result ' + ( j.ok ? 'is-ok' : 'is-error' );
				result.textContent = ( j.message || cfg.failedCart ) + ' ';
				if ( j.ok && j.cart_url ) {
					var a = document.createElement( 'a' );
					a.href = j.cart_url;
					a.textContent = j.cart_label;
					result.appendChild( a );
				}
			} ).catch( function () { btn.disabled = false; result.className = 'fw-shop-buy__result is-error'; result.textContent = cfg.failedCart; } );
		} );
	}

	function initCart( box ) {
		if ( box.fwShopReady ) { return; }
		box.fwShopReady = true;
		function send( path, body, focus ) {
			box.setAttribute( 'aria-busy', 'true' );
			api( path, body ).then( function ( j ) {
				box.removeAttribute( 'aria-busy' );
				if ( typeof j.html === 'string' ) { box.innerHTML = j.html; }
				setCount( j.count );
				var el = focus && box.querySelector( focus );
				if ( el ) { el.focus(); }
			} ).catch( function () { box.removeAttribute( 'aria-busy' ); } );
		}
		box.addEventListener( 'change', function ( e ) {
			// Each line has a key: its variant, or "variant~picks" for one with add-ons.
			var id = e.target.getAttribute && e.target.getAttribute( 'data-fw-shop-qty' );
			if ( id ) { send( 'cart/set', { line: id, qty: Math.max( 0, parseInt( e.target.value, 10 ) || 0 ) }, '[data-fw-shop-qty="' + id + '"]' ); }
		} );
		box.addEventListener( 'click', function ( e ) {
			var b = e.target.closest ? e.target.closest( '[data-fw-shop-remove]' ) : null;
			if ( b ) { send( 'cart/set', { line: b.getAttribute( 'data-fw-shop-remove' ), qty: 0 } ); }
		} );
		box.addEventListener( 'submit', function ( e ) {
			if ( ! e.target.hasAttribute( 'data-fw-shop-coupon' ) ) { return; }
			e.preventDefault();
			var input = e.target.querySelector( 'input[type="text"]' );
			send( 'cart/coupon', { code: input ? input.value : '' }, '#fw-shop-code' );
		} );
	}

	function initCheckout( form ) {
		if ( form.fwShopReady ) { return; }
		form.fwShopReady = true;
		var cfg = window.fwShop || {};
		var choices = form.querySelector( '[data-fw-shop-choices]' ), summary = form.querySelector( '[data-fw-shop-summary]' );
		var result = form.querySelector( '.fw-shop-checkout__result' ), btn = form.querySelector( '.fw-shop-checkout__pay' );
		var asked = 0, dirty = false, typing = 0, pending = null;

		function requote() {
			var v = values( form ), mine = ++asked;
			dirty = false;
			clearTimeout( typing );
			form.setAttribute( 'aria-busy', 'true' );
			var done = function () { if ( mine === asked ) { pending = null; } };
			pending = api( 'checkout/quote', { address: v.address || {}, shipping_method: v.shipping_method || '', payment: v.payment || '', email: v.email || '' } ).then( function ( j ) {
				if ( mine !== asked ) { return; } // a newer answer is on its way
				form.removeAttribute( 'aria-busy' );
				if ( j.reload ) { window.location.reload(); return; }
				if ( typeof j.choices === 'string' ) { choices.innerHTML = j.choices; }
				if ( typeof j.summary === 'string' ) { summary.innerHTML = j.summary; }
				setCount( j.count );
			} ).catch( function () { form.removeAttribute( 'aria-busy' ); } ).then( done );
			return pending;
		}
		form.addEventListener( 'change', function ( e ) {
			if ( e.target.hasAttribute && e.target.hasAttribute( 'data-fw-shop-requote' ) ) { requote(); }
		} );
		// Typing a postcode changes the delivery choices before the field is left: price it as it is typed,
		// so "Place order" pressed straight after typing does not send a choice for the old address.
		form.addEventListener( 'input', function ( e ) {
			if ( ! ( e.target.hasAttribute && e.target.hasAttribute( 'data-fw-shop-requote' ) ) ) { return; }
			dirty = true;
			clearTimeout( typing );
			typing = setTimeout( requote, 600 );
		} );
		// A browser may fill the country in by itself: price for what is really chosen.
		var country = form.querySelector( '[name="address[country]"]' );
		if ( country && country.value ) { requote(); }

		function say( text ) {
			result.textContent = text;
			result.classList.toggle( 'is-error', !! text );
			if ( text ) { result.focus(); }
		}
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( ! form.checkValidity() ) { form.reportValidity(); return; }
			if ( dirty || pending ) {
				// The address changed since it was last priced (or is being priced now: leaving the postcode
				// field for this button starts it): wait for that answer, and when it changes what the customer
				// sees (the delivery choices or the total), show it instead of placing the order.
				var before = summary.innerHTML + '|' + choices.innerHTML;
				( dirty ? requote() : pending ).then( function () {
					if ( summary.innerHTML + '|' + choices.innerHTML === before ) { form.requestSubmit ? form.requestSubmit( btn ) : form.dispatchEvent( new Event( 'submit', { cancelable: true } ) ); }
					else { say( cfg.requoted || '' ); }
				} );
				return;
			}
			say( '' );
			btn.disabled    = true;
			btn.textContent = cfg.placing || btn.textContent;
			api( 'checkout', values( form ) ).then( function ( j ) {
				if ( j && j.ok && j.redirect ) { window.location.href = j.redirect; return; }
				btn.disabled    = false;
				btn.textContent = btn.getAttribute( 'data-label' );
				say( ( j && j.message ) || cfg.failedOrder );
				var field = j && j.field && form.querySelector( '[name="' + j.field + '"], [name="address[' + j.field + ']"]' );
				if ( field ) {
					field.setAttribute( 'aria-invalid', 'true' );
					field.focus();
					field.addEventListener( 'input', function () { field.removeAttribute( 'aria-invalid' ); }, { once: true } );
				}
				if ( j && ( j.field === 'cart' || j.field === 'stock' || j.field === 'shipping' || j.field === 'coupon' ) ) { requote(); }
			} ).catch( function () {
				btn.disabled    = false;
				btn.textContent = btn.getAttribute( 'data-label' );
				say( cfg.failedOrder );
			} );
		} );
	}

	// The header Cart element: a small cart under the icon, read from the API when opened.
	function initHeaderCart( box ) {
		if ( box.fwShopReady ) { return; }
		box.fwShopReady = true;
		var btn   = box.querySelector( '.fw-shop-hcart__btn' );
		var panel = box.querySelector( '.fw-shop-hcart__panel' );
		var mini  = box.querySelector( '[data-fw-shop-mini]' );
		if ( ! btn || ! panel || ! mini ) { return; }
		var stale = true, own = false;
		function fill( j ) {
			own = true;
			setCount( j.count ); // its own answer: not a change from elsewhere
			own = false;
			if ( typeof j.mini === 'string' ) { mini.innerHTML = j.mini; stale = false; }
		}
		function load() {
			mini.setAttribute( 'aria-busy', 'true' );
			api( 'cart?mini=1' ).then( function ( j ) { mini.removeAttribute( 'aria-busy' ); fill( j ); } ).catch( function () { mini.removeAttribute( 'aria-busy' ); } );
		}
		function isOpen() { return ! panel.hidden; }
		function close( focus ) {
			if ( ! isOpen() ) { return; }
			panel.hidden = true;
			btn.setAttribute( 'aria-expanded', 'false' );
			box.classList.remove( 'is-open' );
			if ( focus ) { btn.focus(); }
		}
		function open() {
			// On a phone the panel is fixed under the header: start it just below the icon's row.
			var bar = btn.closest( '.header-row, .site-header, header' ) || btn;
			panel.style.setProperty( '--fw-shop-hcart-top', Math.max( 12, Math.round( bar.getBoundingClientRect().bottom + 8 ) ) + 'px' );
			panel.hidden = false;
			btn.setAttribute( 'aria-expanded', 'true' );
			box.classList.add( 'is-open' );
			if ( stale ) { load(); }
		}
		btn.addEventListener( 'click', function ( e ) {
			// On the cart page itself the link is all that is needed.
			if ( document.querySelector( '[data-fw-shop-cart]' ) ) { return; }
			e.preventDefault();
			isOpen() ? close() : open();
		} );
		mini.addEventListener( 'click', function ( e ) {
			var rm = e.target.closest && e.target.closest( '[data-fw-shop-mini-remove]' );
			if ( ! rm ) { return; }
			rm.disabled = true;
			mini.setAttribute( 'aria-busy', 'true' );
			api( 'cart/set', { line: rm.getAttribute( 'data-fw-shop-mini-remove' ), qty: 0, mini: 1 } ).then( function ( j ) {
				mini.removeAttribute( 'aria-busy' );
				fill( j );
				var next = mini.querySelector( '[data-fw-shop-mini-remove], a' );
				if ( next ) { next.focus(); } else { btn.focus(); }
			} ).catch( function () { rm.disabled = false; mini.removeAttribute( 'aria-busy' ); } );
		} );
		document.addEventListener( 'click', function ( e ) { if ( isOpen() && ! box.contains( e.target ) ) { close(); } } );
		box.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' ) { close( true ); } } );
		box.addEventListener( 'focusout', function ( e ) { if ( isOpen() && e.relatedTarget && ! box.contains( e.relatedTarget ) ) { close(); } } );
		// Something was added or changed elsewhere on the page: read it again (now if open, else on the next open).
		document.addEventListener( 'fw-shop-cart-changed', function () { if ( own ) { return; } stale = true; if ( isOpen() && ! mini.hasAttribute( 'aria-busy' ) ) { load(); } } );
	}

	// A cached page may show an old number in "Cart (n)": ask once.
	function refreshCount() {
		var cfg = window.fwShop || {};
		if ( ! cfg.api || ! document.querySelector( '[data-fw-shop-count]' ) || document.querySelector( '[data-fw-shop-cart]' ) ) { return; }
		if ( document.cookie.indexOf( 'fw_shop_cart=' ) === -1 && ! cfg.user ) { return; }
		api( 'cart' ).then( function ( j ) { setCount( j.count ); } ).catch( function () {} );
	}

	// A card's "Add to cart": one of a product with nothing to choose, without leaving the page.
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '[data-fw-shop-card-add]' ) : null;
		if ( ! b || b.disabled ) { return; }
		var cfg = window.fwShop || {}, note = b.parentNode.querySelector( '.fw-shop-card__note' ), variant = parseInt( b.getAttribute( 'data-fw-shop-card-add' ), 10 ) || 0;
		b.disabled = true;
		b.setAttribute( 'aria-busy', 'true' );
		function done( ok, text ) {
			b.removeAttribute( 'aria-busy' );
			b.classList.toggle( 'is-added', ok );
			if ( ok ) { b.textContent = cfg.added || b.getAttribute( 'data-label' ); }
			if ( note ) { note.textContent = text || ''; note.classList.toggle( 'is-error', ! ok ); note.classList.toggle( 'is-ok', ok ); } // the button says "Added"; the note tells screen readers
			setTimeout( function () {
				b.disabled = false;
				b.classList.remove( 'is-added' );
				b.textContent = b.getAttribute( 'data-label' );
				if ( note && ok ) { note.textContent = ''; }
			}, ok ? 1800 : 0 );
		}
		api( 'cart/add', { variant: variant, qty: 1 } ).then( function ( j ) {
			if ( ! j || ! j.ok ) { done( false, ( j && j.message ) || cfg.failedCart ); return; }
			setCount( j.count );
			done( true, j.message || '' );
			b.dispatchEvent( new CustomEvent( 'fw-shop-cart-added', { bubbles: true, detail: { line: j.line || '', count: j.count, variant: variant, picks: {} } } ) );
		} ).catch( function () { done( false, cfg.failedCart ); } );
	} );

	/* ---------------------------------------------------------------- The cart, for other elements

	   window.fwShopCart is what every element that sells (Product Stage, Product Wall, Book Shelf, Menu Book, Weigh
	   Scale, Seat Map and others) uses to add to the cart, so they all behave alike:
	     add( lines, opts ) -> Promise of the Shop's answer. lines: a variant id, { variant, qty }, or a list of them
	       (added one after another). The cart count on the page is set, and "fw-shop-cart-added" is sent from
	       opts.from (or the document). opts.fly: a picture to fly to the cart (opts.flyOpts: max width, part, x, turn, and
	       cut: true for a see-through picture, cls: a class of your own); opts.icon + opts.from: an icon that
	       rides up from opts.from instead; opts.open: open the header's cart afterwards (when it can be seen).
	     post( path, body ): a call to the Shop's REST API with its key (e.g. "seats/add").
	     fly( img, opts ), flyIcon( from, url ): the flights alone; both bump the cart and return a Promise.
	     target(): the cart count that can be seen (the header's first), or null. open(): open the header's cart.
	     count( n ): set every cart count on the page.
	   With less motion nothing flies; the cart count just bumps. */
	function reduced() {
		return !! ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
	}
	function cartTarget() {
		var to = null;
		[].some.call( document.querySelectorAll( '[data-fw-shop-count]' ), function ( c ) {
			var t = c.closest( 'a,button' ) || c, r = t.getBoundingClientRect();
			if ( r.width && r.height && r.bottom > 0 && r.top < window.innerHeight ) { to = t; return true; }
			return false;
		} );
		return to;
	}
	function bump( to ) {
		to = to || cartTarget();
		if ( ! to ) { return; }
		to.classList.remove( 'fw-shop-bump' );
		void to.offsetWidth;
		to.classList.add( 'fw-shop-bump' );
		setTimeout( function () { to.classList.remove( 'fw-shop-bump' ); }, 560 );
	}
	function fly( img, opts ) {
		opts = opts || {};
		return new Promise( function ( resolve ) {
			var to = cartTarget();
			if ( ! to || ! img || ! img.getBoundingClientRect || ! document.body.animate || reduced() ) { bump( to ); resolve(); return; }
			var r = img.getBoundingClientRect();
			if ( ! r.width || ! r.height ) { bump( to ); resolve(); return; }
			var c = to.getBoundingClientRect(), w = Math.min( opts.max || 220, r.width * ( opts.part || 1 ) ), h = w * ( r.height / r.width );
			var sx = r.left + r.width * ( typeof opts.x === 'number' ? opts.x : 0.5 ) - w / 2, sy = r.top + r.height / 2 - h / 2;
			var f = document.createElement( 'img' );
			f.src = img.currentSrc || img.src;
			f.alt = '';
			f.className = 'fw-shop-fly' + ( opts.cut ? ' fw-shop-fly--cut' : '' ) + ( opts.cls ? ' ' + opts.cls : '' );
			f.style.cssText = 'left:' + sx + 'px;top:' + sy + 'px;width:' + w + 'px;height:' + h + 'px';
			document.body.appendChild( f );
			f.animate( [
				{ transform: 'translate(0,0) scale(1)', opacity: 1 },
				{ transform: 'translate(' + ( c.left + c.width / 2 - sx - w / 2 ) + 'px,' + ( c.top + c.height / 2 - sy - h / 2 ) + 'px) scale(.07) rotate(' + ( opts.turn || 0 ) + 'deg)', opacity: 0.55 }
			], { duration: 800, easing: 'cubic-bezier(.5,0,.75,0)' } ).onfinish = function () { f.remove(); bump( to ); resolve(); };
		} );
	}
	function flyIcon( from, url ) {
		return new Promise( function ( resolve ) {
			var to = cartTarget();
			if ( ! to || ! from || ! url || ! document.body.animate || reduced() ) { bump( to ); resolve(); return; }
			var a = from.getBoundingClientRect(), c = to.getBoundingClientRect();
			var x0 = a.left + a.width / 2 - 23, y0 = a.top - 40, x1 = c.left + c.width / 2 - 23, y1 = c.top + c.height / 2 - 18;
			var f = document.createElement( 'img' );
			f.src = url;
			f.alt = '';
			f.className = 'fw-shop-fly fw-shop-fly--icon';
			document.body.appendChild( f );
			f.animate( [
				{ transform: 'translate(' + x0 + 'px,' + ( y0 + 30 ) + 'px)', opacity: 0 },
				{ transform: 'translate(' + x0 + 'px,' + y0 + 'px)', opacity: 1, offset: 0.12 },
				{ transform: 'translate(' + ( x0 + 40 ) + 'px,' + y0 + 'px) rotate(-14deg)', offset: 0.3 },
				{ transform: 'translate(' + ( ( x0 + x1 ) / 2 ) + 'px,' + ( Math.min( y0, y1 ) - 60 ) + 'px) rotate(-8deg)', offset: 0.65 },
				{ transform: 'translate(' + x1 + 'px,' + y1 + 'px) scale(.5)', opacity: 0 }
			], { duration: 1300, easing: 'cubic-bezier(.5,0,.3,1)' } ).onfinish = function () { f.remove(); bump( to ); resolve(); };
		} );
	}
	function openHeader() {
		var box = document.querySelector( '[data-fw-shop-hcart]' ), b = box && box.querySelector( '.fw-shop-hcart__btn' ), r = b && b.getBoundingClientRect();
		if ( r && r.bottom > 0 && r.top < window.innerHeight && b.getAttribute( 'aria-expanded' ) !== 'true' ) { b.click(); }
	}
	function addLines( lines, opts ) {
		opts = opts || {};
		var list = ( Array.isArray( lines ) ? lines : [ lines ] ).map( function ( l ) {
			return typeof l === 'object' && l ? l : { variant: parseInt( l, 10 ) || 0, qty: 1 };
		} ).filter( function ( l ) { return l.variant && ( l.qty || 1 ) > 0; } );
		var results = [], chain = Promise.resolve( { ok: true } );
		list.forEach( function ( l ) {
			chain = chain.then( function ( prev ) {
				if ( prev && prev.ok === false ) { return prev; }
				var body = {}, k;
				for ( k in l ) { if ( Object.prototype.hasOwnProperty.call( l, k ) ) { body[ k ] = l[ k ]; } }
				body.qty = body.qty || 1;
				return api( 'cart/add', body ).then( function ( j ) { j = j || {}; results.push( j ); return j; } );
			} );
		} );
		return chain.then( function ( j ) {
			j = j || {};
			var out = {}, k;
			for ( k in j ) { if ( Object.prototype.hasOwnProperty.call( j, k ) ) { out[ k ] = j[ k ]; } }
			out.ok = results.length > 0 && results.every( function ( x ) { return x && x.ok; } );
			out.results = results;
			if ( typeof j.count !== 'undefined' ) { setCount( j.count ); }
			if ( out.ok ) {
				var from = opts.from || document;
				from.dispatchEvent( new CustomEvent( 'fw-shop-cart-added', { bubbles: true, detail: {
					line: j.line || '', count: j.count, variant: list.length === 1 ? list[ 0 ].variant : list.map( function ( l ) { return l.variant; } ), picks: opts.picks || {}
				} } ) );
				var after = opts.icon && opts.from ? flyIcon( opts.from, opts.icon ) : ( opts.fly ? fly( opts.fly, opts.flyOpts ) : Promise.resolve( bump() ) );
				if ( opts.open ) { after.then( openHeader ); }
			}
			return out;
		} ).catch( function () {
			return { ok: false, message: ( window.fwShop && window.fwShop.failedCart ) || '', results: results };
		} );
	}
	window.fwShopCart = {
		version: 1,
		add: addLines,
		post: function ( path, body ) { return api( path, body ); },
		count: setCount,
		fly: fly,
		flyIcon: flyIcon,
		bump: bump,
		target: cartTarget,
		open: openHeader
	};

	function init( scope ) {
		var root = scope && scope.querySelectorAll ? scope : document;
		root.querySelectorAll( '[data-fw-shop-buy]' ).forEach( initBuy );
		root.querySelectorAll( '[data-fw-shop-cart]' ).forEach( initCart );
		root.querySelectorAll( '[data-fw-shop-hcart]' ).forEach( initHeaderCart );
		root.querySelectorAll( '[data-fw-shop-checkout]' ).forEach( initCheckout );
		root.querySelectorAll( '[data-fw-shop-product]' ).forEach( initProduct );
		root.querySelectorAll( '[data-fw-shop-enquiry]' ).forEach( initEnquiry );
		root.querySelectorAll( '[data-fw-shop-open]' ).forEach( function ( b ) {
			if ( b.fwShopReady ) { return; }
			b.fwShopReady = true;
			b.addEventListener( 'click', function () {
				var d = document.getElementById( b.getAttribute( 'data-fw-shop-open' ) );
				if ( ! d ) { return; }
				d.showModal ? d.showModal() : d.setAttribute( 'open', '' );
				var first = d.querySelector( 'input:not([type="hidden"]):not([name="website"])' );
				if ( first ) { first.focus(); }
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () { init(); refreshCount(); } );
	} else {
		init();
		refreshCount();
	}
	window.fwShortcodeInit = window.fwShortcodeInit || [];
	window.fwShortcodeInit.push( init );
}() );
