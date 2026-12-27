/* Shop: the Product form element (fill a box). Counts, the box, the receipt and "Add to cart".
   The receipt shows a first sum at once from the prices on the cards; the one that counts is asked for (cart/price with partial), the line is
   checked again by the cart when it is added. Needs shop.js's settings (window.fwShop). */
( function () {
	'use strict';

	var noncePromise;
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
			return fetch( cfg.api + path, { method: 'POST', headers: headers, body: JSON.stringify( body ), credentials: 'same-origin' } );
		} ).then( function ( r ) { return r.json().catch( function () { return {}; } ); } );
	}
	function fmt( t, a, b ) { return String( t || '' ).replace( '%1$d', a ).replace( '%2$d', b ).replace( '%d', a ); }
	function still() { return window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches; }
	function fire( el, name, detail ) { el.dispatchEvent( new CustomEvent( name, { bubbles: true, detail: detail } ) ); }
	function esc( s ) { var d = document.createElement( 'div' ); d.textContent = s; return d.innerHTML; }

	function initForm( root ) {
		if ( root.fwShopReady ) { return; }
		root.fwShopReady = true;
		var tabs    = root.querySelectorAll( '[data-fw-shop-pf-tab]' );
		var panels  = root.querySelectorAll( '[data-fw-shop-pf-panel]' );
		var side    = root.querySelector( '.fw-shop-pf__side' );
		var boxEl   = root.querySelector( '.fw-shop-pf__box' );
		var slotsEl = root.querySelector( '.fw-shop-pf__slots' );
		var tally   = root.querySelector( '[data-fw-shop-pf-tally]' );
		var lines   = root.querySelector( '[data-fw-shop-pf-lines]' );
		var note    = root.querySelector( '[data-fw-shop-pf-note]' );
		var total   = root.querySelector( '[data-fw-shop-pf-total]' );
		var cur     = null;
		try { cur = JSON.parse( root.getAttribute( 'data-money' ) || 'null' ); } catch ( e ) { cur = null; }
		var add     = root.querySelector( '[data-fw-shop-pf-add]' );
		var reset   = root.querySelector( '[data-fw-shop-pf-reset]' );
		var result  = root.querySelector( '[data-fw-shop-pf-result]' );
		var panel   = null, order = [], busy = false, asked = 0, timer;

		function groups() { return panel.querySelectorAll( '.fw-shop-pf__group' ); }
		function cards( g ) { return g.querySelectorAll( '.fw-shop-pf__card' ); }
		function n( card ) { return parseInt( card.getAttribute( 'data-n' ), 10 ) || 0; }
		function count( g ) { var t = 0; cards( g ).forEach( function ( c ) { t += n( c ); } ); return t; }
		function boxGroup() { var k = panel.getAttribute( 'data-box' ); return k ? panel.querySelector( '.fw-shop-pf__group[data-group="' + k + '"]' ) : null; }
		function picks() {
			var out = {};
			groups().forEach( function ( g ) {
				var mine = {}, any = false;
				cards( g ).forEach( function ( c ) { if ( n( c ) ) { mine[ c.getAttribute( 'data-choice' ) ] = n( c ); any = true; } } );
				if ( any ) { out[ g.getAttribute( 'data-group' ) ] = mine; }
			} );
			return out;
		}
		function complete() {
			var ok = true;
			groups().forEach( function ( g ) {
				var t = count( g ), min = +g.getAttribute( 'data-min' ), max = +g.getAttribute( 'data-max' );
				if ( t < min || ( max && t > max ) ) { ok = false; }
			} );
			return ok;
		}

		/* ---------------------------------------------------------------- The box */
		function layout() {
			if ( ! boxEl ) { return; }
			var slots = +panel.getAttribute( 'data-slots' );
			side.classList.toggle( 'is-boxless', ! slots );
			if ( ! slots ) { slotsEl.innerHTML = ''; return; }
			var c = +panel.getAttribute( 'data-cols' ), r = +panel.getAttribute( 'data-rows' );
			boxEl.style.setProperty( '--cols', c );
			boxEl.style.setProperty( '--rows', r );
			boxEl.style.setProperty( '--ratio', r === 1 ? Math.max( 1.6, c * 0.95 ) : ( c / r ) * 1.1 );
			var html = '';
			for ( var i = 0; i < slots; i++ ) { html += '<div class="fw-shop-pf__slot"></div>'; }
			slotsEl.innerHTML = html;
			order.forEach( function ( key, i ) { fillSlot( slotsEl.children[ i ], key ); } );
			size();
		}
		function size() {
			if ( ! boxEl || ! slotsEl.children.length ) { return; }
			boxEl.style.setProperty( '--h', Math.round( slotsEl.children[ 0 ].offsetWidth * 0.92 ) );
		}
		function imgFor( key ) {
			var bg = boxGroup(), c = bg && bg.querySelector( '[data-choice="' + key + '"]' );
			return c ? c.getAttribute( 'data-img' ) : '';
		}
		function fillSlot( slot, key ) {
			if ( ! slot ) { return; }
			var src = imgFor( key );
			slot.innerHTML = src ? '<img src="' + esc( src ) + '" alt="">' : '<span class="fw-shop-pf__dot"></span>';
		}
		// A picture flies from its card into the next free slot, along an arc, and lands with a little squash.
		function fly( card, slot, key ) {
			var from = card.querySelector( 'img.fw-shop-pf__img' );
			if ( ! slot ) { return; }
			if ( ! from || still() || ! slot.getBoundingClientRect().width || ! from.animate ) { fillSlot( slot, key ); return; }
			var a = from.getBoundingClientRect(), b = slot.getBoundingClientRect();
			var img = document.createElement( 'img' );
			img.src = from.currentSrc || from.src;
			img.alt = '';
			img.className = 'fw-shop-pf__flying';
			img.style.left = a.left + 'px';
			img.style.top = a.top + 'px';
			img.style.width = a.width + 'px';
			document.body.appendChild( img );
			var tw = b.width * 1.18, dx = b.left + b.width / 2 - tw / 2 - a.left, dy = b.top - b.height * 0.35 - a.top, sc = tw / a.width;
			img.animate( [
				{ transform: 'translate(0,0) scale(1)' },
				{ transform: 'translate(' + dx * 0.5 + 'px,' + ( dy * 0.5 - 140 ) + 'px) scale(' + ( 1 + sc ) / 2 + ') rotate(-8deg)' },
				{ transform: 'translate(' + dx + 'px,' + dy + 'px) scale(' + sc + ')' }
			], { duration: 720, easing: 'cubic-bezier(.3,.1,.3,1)' } ).onfinish = function () {
				img.remove();
				if ( order.indexOf( key ) === -1 || slot.parentNode !== slotsEl ) { return; } // taken out meanwhile
				fillSlot( slot, key );
				var landed = slot.firstChild;
				if ( landed && landed.animate ) {
					landed.animate( [
						// The squash uses scale on its own, so a theme's resting transform stays as it is.
						{ scale: '1.12 .86 .86' },
						{ scale: '1' }
					], { duration: 380, easing: 'cubic-bezier(.2,1.6,.4,1)' } );
				}
			};
		}

		/* ---------------------------------------------------------------- Counts and the receipt */
		function render() {
			var full = true;
			groups().forEach( function ( g ) {
				var t = count( g ), max = +g.getAttribute( 'data-max' ), one = ! +g.getAttribute( 'data-repeat' );
				var gfull = !! max && t >= max;
				cards( g ).forEach( function ( c ) {
					var k = n( c ), left = c.hasAttribute( 'data-left' ) ? +c.getAttribute( 'data-left' ) : Infinity;
					var out = c.classList.contains( 'is-out' );
					c.querySelector( '.fw-shop-pf__n' ).textContent = k;
					c.classList.toggle( 'is-picked', k > 0 );
					c.querySelector( '[data-step="-1"]' ).disabled = k <= 0;
					// A group of one swaps its pick; any other stops at its limit.
					c.querySelector( '[data-step="1"]' ).disabled = out || k >= left || ( one && k >= 1 ) || ( gfull && max !== 1 );
				} );
				g.classList.toggle( 'is-full', gfull );
			} );
			var bg = boxGroup() || groups()[ 0 ];
			if ( tally ) {
				if ( bg ) {
					var t = count( bg ), max = +bg.getAttribute( 'data-max' );
					tally.innerHTML = max ? fmt( root.getAttribute( 'data-of' ), '<b>' + t + '</b>', max ) : ( t ? fmt( root.getAttribute( 'data-some' ), '<b>' + t + '</b>' ) : '' );
				} else { tally.textContent = ''; }
			}
			full = complete();
			var out = panel.getAttribute( 'data-out' ) === '1';
			if ( ! busy ) {
				add.disabled = out || ! full;
				add.textContent = out ? add.getAttribute( 'data-out' ) : add.getAttribute( 'data-label' );
			}
			root.classList.toggle( 'is-complete', full );
			quote();
		}
		function baseLine() {
			return '<li class="fw-shop-pf__base"><span>' + esc( panel.getAttribute( 'data-title' ) ) + '</span><span>' + esc( panel.getAttribute( 'data-base' ) ) + '</span></li>';
		}
		function money( v ) {
			var d = cur.d, neg = v < 0, x = Math.abs( v ).toFixed( d ).split( '.' );
			return ( neg ? '-' : '' ) + cur.s + x[0].replace( /\B(?=(\d{3})+(?!\d))/g, cur.t ) + ( d ? cur.p + x[1] : '' );
		}
		function quote() {
			if ( ! lines ) { return; }
			clearTimeout( timer );
			var mine = ++asked, p = picks(), prices = lines.fwPrices || {};
			if ( lines.getAttribute( 'data-for' ) !== panel.getAttribute( 'data-variant' ) ) {
				lines.setAttribute( 'data-for', panel.getAttribute( 'data-variant' ) );
				total.textContent = panel.getAttribute( 'data-base' );
			}
			// Drawn at once from the cards, with a first sum from the prices on them (the dearest
			// picks are the free ones, as on the server); the API's answer then replaces it.
			var html = baseLine(), sum = parseFloat( panel.getAttribute( 'data-base-n' ) ) || 0, priced = true;
			groups().forEach( function ( g ) {
				var units = [], free = +g.getAttribute( 'data-free' ) || 0, cost = {};
				cards( g ).forEach( function ( c ) {
					var k = n( c ), each = parseFloat( c.getAttribute( 'data-price' ) );
					if ( isNaN( each ) ) { priced = false; each = 0; }
					for ( var u = 0; u < k; u++ ) { units.push( [ c.getAttribute( 'data-choice' ), each ] ); }
				} );
				units.sort( function ( a, b ) { return b[1] - a[1]; } );
				units.forEach( function ( u, i ) { cost[ u[0] ] = ( cost[ u[0] ] || 0 ) + ( i < free ? 0 : u[1] ); } );
				cards( g ).forEach( function ( c ) {
					var k = n( c ), label = c.getAttribute( 'data-label' ), key = c.getAttribute( 'data-choice' );
					if ( ! k ) { return; }
					var own = cost[ key ] || 0, shown = prices[ k + '|' + label ];
					sum += own;
					if ( cur ) { shown = own > 0 ? '+' + money( own ) : ''; } else if ( undefined === shown ) { shown = ''; }
					html += '<li><span>' + k + ' &times; ' + esc( label ) + '</span><span>' + esc( shown ) + '</span></li>';
				} );
			} );
			lines.innerHTML = html;
			if ( priced && cur ) { total.textContent = money( sum ); }
			if ( ! Object.keys( p ).length ) {
				// Nothing picked: the total is the product's own price.
				total.textContent = panel.getAttribute( 'data-base' );
				note.textContent = '';
				return;
			}
			timer = setTimeout( function () {
				api( 'cart/price', { variant: +panel.getAttribute( 'data-variant' ), qty: 1, addons: p, partial: 1 } ).then( function ( j ) {
					if ( mine !== asked ) { return; } // a newer answer is on its way
					if ( ! j || ! j.ok ) { note.textContent = ( j && j.message ) || ''; return; }
					var html = baseLine(), known = {};
					( j.receipt || [] ).forEach( function ( l ) {
						known[ l.qty + '|' + l.label ] = l.price_html || '';
						html += '<li><span>' + l.qty + ' &times; ' + esc( l.label ) + '</span><span>' + esc( l.price_html || '' ) + '</span></li>';
					} );
					lines.fwPrices = known;
					lines.innerHTML = html;
					total.textContent = j.total_html || '';
					note.textContent = '';
				} ).catch( function () {} );
			}, 150 );
		}
		function changed( g ) {
			render();
			fire( g, 'fw-shop-addons-change', { group: g.getAttribute( 'data-group' ), count: count( g ), max: +g.getAttribute( 'data-max' ), picks: picks() } );
			var max = +g.getAttribute( 'data-max' );
			if ( max && count( g ) === max ) { fire( g, 'fw-shop-addons-full', { group: g.getAttribute( 'data-group' ), count: max } ); }
		}
		function step( card, by ) {
			var g = card.closest( '.fw-shop-pf__group' ), key = card.getAttribute( 'data-choice' );
			var isBox = g === boxGroup(), max = +g.getAttribute( 'data-max' );
			if ( by > 0 ) {
				// A group that takes one: picking another moves the pick.
				if ( max === 1 && count( g ) >= 1 ) { cards( g ).forEach( function ( c ) { c.setAttribute( 'data-n', 0 ); } ); }
				card.setAttribute( 'data-n', n( card ) + 1 );
				if ( isBox && slotsEl ) {
					order.push( key );
					fly( card, slotsEl.children[ order.length - 1 ], key );
				}
			} else if ( n( card ) > 0 ) {
				card.setAttribute( 'data-n', n( card ) - 1 );
				if ( isBox && slotsEl ) {
					order.splice( order.lastIndexOf( key ), 1 );
					for ( var i = 0; i < slotsEl.children.length; i++ ) {
						order[ i ] ? fillSlot( slotsEl.children[ i ], order[ i ] ) : ( slotsEl.children[ i ].innerHTML = '' );
					}
				}
			}
			changed( g );
		}
		function clear() {
			order = [];
			panels.forEach( function ( p ) { p.querySelectorAll( '.fw-shop-pf__card' ).forEach( function ( c ) { c.setAttribute( 'data-n', 0 ); } ); } );
			if ( boxEl ) { boxEl.classList.remove( 'is-closed' ); }
			layout();
			render();
		}

		/* ---------------------------------------------------------------- Tabs */
		function show( i ) {
			var next = root.querySelector( '[data-fw-shop-pf-panel="' + i + '"]' );
			if ( ! next || next === panel ) { return; }
			var before = panel ? picks() : {}, prevOrder = order.slice();
			panels.forEach( function ( p ) { p.hidden = p !== next; } );
			tabs.forEach( function ( t ) { t.setAttribute( 'aria-pressed', String( t.getAttribute( 'data-fw-shop-pf-tab' ) === String( i ) ) ); } );
			panel = next;
			// Keep what was picked where the same choice is offered, up to the new limits.
			order = [];
			panel.querySelectorAll( '.fw-shop-pf__card' ).forEach( function ( c ) { c.setAttribute( 'data-n', 0 ); } );
			var bg = boxGroup(), bgKey = bg ? bg.getAttribute( 'data-group' ) : '';
			groups().forEach( function ( g ) {
				var key = g.getAttribute( 'data-group' ), max = +g.getAttribute( 'data-max' ), mine = before[ key ] || {}, t = 0;
				var seq = key === bgKey ? prevOrder : Object.keys( mine ).reduce( function ( a, k ) { for ( var x = 0; x < mine[ k ]; x++ ) { a.push( k ); } return a; }, [] );
				seq.forEach( function ( k ) {
					var c = g.querySelector( '[data-choice="' + k + '"]' );
					if ( ! c || c.classList.contains( 'is-out' ) || ( max && t >= max ) ) { return; }
					var left = c.hasAttribute( 'data-left' ) ? +c.getAttribute( 'data-left' ) : Infinity;
					if ( n( c ) >= left || ( ! +g.getAttribute( 'data-repeat' ) && n( c ) >= 1 ) ) { return; }
					c.setAttribute( 'data-n', n( c ) + 1 );
					t++;
					if ( key === bgKey ) { order.push( k ); }
				} );
			} );
			if ( boxEl ) { boxEl.classList.remove( 'is-closed' ); }
			layout();
			render();
		}

		/* ---------------------------------------------------------------- Add to cart */
		function setCount( c ) {
			if ( typeof c === 'undefined' ) { return; }
			document.querySelectorAll( '[data-fw-shop-count]' ).forEach( function ( el ) { el.textContent = c; el.setAttribute( 'data-n', c ); } );
			document.dispatchEvent( new CustomEvent( 'fw-shop-cart-changed', { detail: { count: c } } ) );
		}
		function headerCart() {
			var box = document.querySelector( '[data-fw-shop-hcart]' ) || document.querySelector( '.fw-shop-hcart' );
			if ( ! box ) { return; }
			box.classList.remove( 'is-bump' );
			void box.offsetWidth; // restart the bump
			box.classList.add( 'is-bump' );
			var btn = box.querySelector( '.fw-shop-hcart__btn' ), r = btn && btn.getBoundingClientRect();
			// Open the small cart only when its icon can be seen (a header that has scrolled away stays shut).
			if ( root.getAttribute( 'data-after' ) === 'open' && box.hasAttribute( 'data-fw-shop-hcart' ) && r && r.bottom > 0 && r.top < window.innerHeight && btn.getAttribute( 'aria-expanded' ) !== 'true' ) {
				btn.click();
			}
		}
		add.addEventListener( 'click', function () {
			if ( add.disabled || ! complete() ) { return; }
			busy = true;
			add.disabled = true;
			result.textContent = '';
			result.className = 'fw-shop-pf__result';
			var p = picks();
			api( 'cart/add', { variant: +panel.getAttribute( 'data-variant' ), qty: 1, addons: p } ).then( function ( j ) {
				setCount( j && j.count );
				if ( ! j || ! j.ok ) {
					busy = false;
					result.className = 'fw-shop-pf__result is-error';
					result.textContent = ( j && j.message ) || root.getAttribute( 'data-failed' );
					render();
					return;
				}
				result.className = 'fw-shop-pf__result is-ok';
				result.textContent = j.message || '';
				add.textContent = root.getAttribute( 'data-added' );
				fire( root, 'fw-shop-cart-added', { line: j.line || '', count: j.count, variant: +panel.getAttribute( 'data-variant' ), picks: p } );
				// The lid closes on the box now that it is in the cart; then the cart opens and the box starts again.
				var lid = boxEl && ! side.classList.contains( 'is-boxless' );
				if ( lid ) { boxEl.classList.add( 'is-closed' ); }
				setTimeout( headerCart, lid && ! still() ? 1100 : 0 );
				setTimeout( function () { busy = false; clear(); }, lid ? 2200 : 900 );
			} ).catch( function () {
				busy = false;
				result.className = 'fw-shop-pf__result is-error';
				result.textContent = root.getAttribute( 'data-failed' );
				render();
			} );
		} );

		root.addEventListener( 'click', function ( e ) {
			var s = e.target.closest ? e.target.closest( '[data-step]' ) : null;
			if ( s && ! s.disabled && root.contains( s ) && ! busy ) { step( s.closest( '.fw-shop-pf__card' ), +s.getAttribute( 'data-step' ) ); return; }
			var t = e.target.closest ? e.target.closest( '[data-fw-shop-pf-tab]' ) : null;
			if ( t && ! busy ) { show( t.getAttribute( 'data-fw-shop-pf-tab' ) ); }
		} );
		if ( reset ) { reset.addEventListener( 'click', function () { if ( ! busy ) { result.textContent = ''; clear(); } } ); }

		// On a phone the box sticks to the top while the cards scroll: below a header that stays on screen.
		function stick() {
			var h = document.querySelector( '.site-header' ), top = 0;
			if ( h ) {
				var cs = getComputedStyle( h );
				if ( cs.position === 'fixed' || cs.position === 'sticky' ) { top = Math.max( 0, Math.round( h.getBoundingClientRect().bottom ) ); }
			}
			root.style.setProperty( '--fw-shop-pf-stick', top + 'px' );
		}
		window.addEventListener( 'resize', function () { size(); stick(); } );
		stick();

		var first = root.querySelector( '[data-fw-shop-pf-panel]:not([hidden])' ) || panels[ 0 ];
		show( first.getAttribute( 'data-fw-shop-pf-panel' ) );
	}

	function init( scope ) {
		var root = scope && scope.querySelectorAll ? scope : document;
		root.querySelectorAll( '[data-fw-shop-pf]' ).forEach( initForm );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () { init(); } );
	} else {
		init();
	}
	window.fwShortcodeInit = window.fwShortcodeInit || [];
	window.fwShortcodeInit.push( init );
}() );
