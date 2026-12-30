/* Shop: the Product Builder element. One product built from its add-ons, seen from straight above:
   the first group (one choice) fills the floor, the others land as whole cut-out heaps in places round
   the rim, the "middle" group as soft dollops in the centre. Step tabs, a tray of dishes (tap or drag
   one in), Undo, and Add to cart with the price on the button. The browser sends only the picks
   (cart/add); the Shop prices the line on the server. Needs shop.js's settings (window.fwShop). */
( function () {
	'use strict';

	var SVGNS = 'http://www.w3.org/2000/svg';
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
	function still() { return window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches; }
	function esc( s ) { return String( s ).replace( /[&<>"]/g, function ( m ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ m ]; } ); }
	function fmt( t ) { var a = [].slice.call( arguments, 1 ), i = 0; return String( t || '' ).replace( /%(\d)\$[sd]|%[sd]/g, function ( m, n ) { return n ? a[ n - 1 ] : a[ i++ ]; } ); }
	function fire( el, name, detail ) { el.dispatchEvent( new CustomEvent( name, { bubbles: true, detail: detail } ) ); }
	function rng( seed ) { var s = seed * 9301 + 49297; return function () { s = ( s * 9301 + 49297 ) % 233280; return s / 233280; }; }
	function hash( str ) { var h = 7; for ( var i = 0; i < str.length; i++ ) { h = ( h * 31 + str.charCodeAt( i ) ) % 100000; } return h; }
	function el( name, attrs, parent ) {
		var e = document.createElementNS( SVGNS, name );
		for ( var k in attrs ) { if ( Object.prototype.hasOwnProperty.call( attrs, k ) ) { e.setAttribute( k, attrs[ k ] ); } }
		if ( parent ) { parent.appendChild( e ); }
		return e;
	}
	/* A soft, slightly uneven round shape (the mask of a dollop). */
	function blob( rx, ry, am, r ) {
		var n = 22, pts = [], d = '', i;
		for ( i = 0; i < n; i++ ) {
			var t = i / n * Math.PI * 2, wob = 1 + ( r() - 0.5 ) * 0.22 + Math.sin( t * 3 + r() * 6 ) * 0.06, lx = Math.cos( t ) * rx * wob, ly = Math.sin( t ) * ry * wob;
			pts.push( [ lx * Math.cos( am ) - ly * Math.sin( am ), lx * Math.sin( am ) + ly * Math.cos( am ) ] );
		}
		for ( i = 0; i < n; i++ ) {
			var p = pts[ i ], q = pts[ ( i + 1 ) % n ], m = [ ( p[0] + q[0] ) / 2, ( p[1] + q[1] ) / 2 ];
			d += ( i ? ' Q' : 'M' + ( ( pts[ n - 1 ][0] + p[0] ) / 2 ).toFixed( 1 ) + ' ' + ( ( pts[ n - 1 ][1] + p[1] ) / 2 ).toFixed( 1 ) + ' Q' ) + p[0].toFixed( 1 ) + ' ' + p[1].toFixed( 1 ) + ' ' + m[0].toFixed( 1 ) + ' ' + m[1].toFixed( 1 );
		}
		return d + 'Z';
	}
	// Middle dollops: x, y, radius. Neighbours sit apart so none covers another (one alone sits in the centre).
	var MIDDLE = [ [ -19, -10, 23 ], [ 20, 14, 20 ], [ -10, 27, 17 ], [ 11, -29, 16 ], [ 33, -9, 15 ], [ -35, 12, 15 ] ];
	var uid = 0;

	function init( root ) {
		if ( root.fwShopPb ) { return; }
		var data;
		try { data = JSON.parse( root.querySelector( '.fw-shop-pb__data' ).textContent ); } catch ( e ) { return; }
		if ( ! data || ! data.variant || ! data.groups || ! data.groups.length ) { return; }
		root.fwShopPb = true;
		var T = data.text, cur = data.money, SLOTS = data.slots, SIZE = data.heap * 2;   // floor = 200 units across
		var BQ = data.bouquet || null;   // the bouquet layout: stems in a wrap, seen from the front
		var id = 'pb' + ( ++uid );
		function money( v ) {
			var x = Math.abs( v ).toFixed( cur.d ).split( '.' );
			return ( v < 0 ? '-' : '' ) + cur.s + x[0].replace( /\B(?=(\d{3})+(?!\d))/g, cur.t ) + ( cur.d ? cur.p + x[1] : '' );
		}

		/* the steps and the choices */
		var GROUPS = data.groups, ITEM = {}, FILL = null, MID = null;
		GROUPS.forEach( function ( g, gi ) {
			g.i = gi;
			if ( g.role === 'fill' ) { FILL = g; }
			if ( g.role === 'middle' ) { MID = g; }
			g.choices.forEach( function ( c ) { c.g = g; ITEM[ g.key + ':' + c.key ] = c; } );
		} );
		var key = function ( c ) { return c.g.key + ':' + c.key; };
		// Rim heaps never overlap their neighbours: a crowded rim draws them smaller.
		var heapSize = Math.min( SIZE, 2 * Math.PI * 62 / SLOTS * 1.08 );

		/* ---------- the markup ---------- */
		var bowlEl = root.querySelector( '.fw-shop-pb__bowl' ), inner = root.querySelector( '.fw-shop-pb__in' );
		var lid = root.querySelector( '.fw-shop-pb__lid' ), panel = root.querySelector( '.fw-shop-pb__panel' );
		if ( ! BQ ) inner.insertAdjacentHTML( 'afterbegin',
			'<svg class="fw-shop-pb__svg" viewBox="-100 -100 200 200" aria-hidden="true"><defs>' +
			'<clipPath id="' + id + '-in"><circle r="100"/></clipPath>' +
			'<filter id="' + id + '-soft" x="-10%" y="-10%" width="120%" height="120%"><feGaussianBlur stdDeviation="1.4"/></filter>' +
			'<filter id="' + id + '-lift" x="-20%" y="-20%" width="140%" height="140%"><feDropShadow dx="0" dy="1.2" stdDeviation="1.4" flood-color="#3a2410" flood-opacity=".28"/></filter>' +
			'</defs><g clip-path="url(#' + id + '-in)"><g class="fw-shop-pb__l-fill"></g><g class="fw-shop-pb__l-rim"></g><g class="fw-shop-pb__l-mid"></g></g></svg>' );
		var steps = GROUPS.map( function ( g, i ) {
			return '<button type="button" role="tab" class="fw-shop-pb__step" data-step="' + i + '" aria-selected="false"><i>' + ( i + 1 ) + '</i>' + esc( g.name ) + '</button>';
		} ).join( '' );
		// PHP prints the panel already (so its room is kept before this runs); only build it when missing.
		var nojs = panel.querySelector( '.fw-shop-pb__nojs' );
		if ( nojs ) { nojs.remove(); }
		if ( ! panel.querySelector( '.fw-shop-pb__steps' ) ) panel.innerHTML =
			'<div class="fw-shop-pb__steps" role="tablist" aria-label="' + esc( T.steps ) + '" style="--n:' + GROUPS.length + '">' + steps + '</div>' +
			'<p class="fw-shop-pb__hint" aria-live="polite"></p>' +
			'<div class="fw-shop-pb__tray" role="tabpanel"></div>' +
			'<div class="fw-shop-pb__dock"><div class="fw-shop-pb__actions">' +
			'<button class="fw-shop-pb__undo" type="button" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4 4 9l5 5M4 9h10a6 6 0 0 1 0 12h-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>' + esc( T.undo ) + '</button>' +
			'<button class="fw-shop-pb__add" type="button" disabled><span>' + esc( T.button ) + '</span> <b class="fw-shop-pb__price">' + money( data.price ) + '</b></button>' +
			'</div></div>';
		root.classList.add( 'is-live' );
		if ( lid ) { lid.hidden = false; }
		var toast = document.createElement( 'p' );
		toast.className = 'fw-shop-pb-toast';
		toast.setAttribute( 'role', 'status' );
		document.body.appendChild( toast );
		function say( t, ms ) {
			toast.textContent = t;
			toast.classList.add( 'is-on' );
			clearTimeout( say.t );
			say.t = setTimeout( function () { toast.classList.remove( 'is-on' ); }, ms || 2600 );
		}

		/* ---------- the container ---------- */
		var svg = BQ ? null : inner.querySelector( 'svg' ), defs = svg && svg.querySelector( 'defs' );
		var lFill = svg && svg.querySelector( '.fw-shop-pb__l-fill' ), lRim = svg && svg.querySelector( '.fw-shop-pb__l-rim' ), lMid = svg && svg.querySelector( '.fw-shop-pb__l-mid' );
		var placed = {};
		function slotAt( slot, k ) {
			var r = rng( hash( k ) + slot * 17 ), am = slot * Math.PI * 2 / SLOTS - Math.PI / 2, cr = 60 + r() * 6;
			return { x: Math.cos( am ) * cr, y: Math.sin( am ) * cr, deg: slot * 360 / SLOTS };
		}
		function midAt( n ) {
			if ( MID && MID.max === 1 ) { return { x: 0, y: 0, r: 26 }; }
			var m = MIDDLE[ n % MIDDLE.length ];
			return { x: m[0], y: m[1], r: m[2] };
		}
		function dollop( g, c, rad, seed ) {
			var mid = id + '-m' + ( ++uid ), r = rng( seed ), m = el( 'mask', { id: mid, maskUnits: 'userSpaceOnUse', x: -60, y: -60, width: 120, height: 120 }, defs );
			el( 'path', { d: blob( rad, rad * 0.9, r() * 3, r ), fill: '#fff', filter: 'url(#' + id + '-soft)' }, m );
			el( 'image', { href: c.img, x: -rad * 1.4, y: -rad * 1.4, width: rad * 2.8, height: rad * 2.8, preserveAspectRatio: 'xMidYMid slice', mask: 'url(#' + mid + ')' }, g );
		}
		function land( g, frames, ms ) {
			if ( ! still() && g.animate ) { g.animate( frames, { duration: ms, easing: 'cubic-bezier(.3,.7,.3,1)' } ); }
		}
		var bowl = {
			fill: function ( c, animate ) {
				var old = [].slice.call( lFill.children );
				if ( c ) {
					var g = el( 'g', { class: 'fw-shop-pb__piece' }, lFill );
					el( 'image', { href: c.big || c.img, x: -104, y: -104, width: 208, height: 208, preserveAspectRatio: 'xMidYMid slice' }, g );
					if ( animate ) { land( g, [ { transform: 'scale(.55)', opacity: 0 }, { transform: 'scale(1.06)', opacity: 1, offset: 0.65 }, { transform: 'scale(.98)', offset: 0.82 }, { transform: 'scale(1)' } ], 650 ); }
				}
				old.forEach( function ( o ) {
					if ( animate && ! still() && o.animate ) {
						o.animate( [ { opacity: 1 }, { opacity: 0 } ], { duration: 400, delay: 250, fill: 'forwards' } ).finished.then( function () { o.remove(); } );
					} else { o.remove(); }
				} );
				bowlEl.classList.toggle( 'has-fill', !! c );
			},
			rim: function ( c, slot, animate ) {
				if ( slot >= SLOTS ) { return; } // past the places drawn: it still counts
				var w = slotAt( slot, key( c ) );
				var outer = el( 'g', { transform: 'translate(' + w.x.toFixed( 1 ) + ' ' + w.y.toFixed( 1 ) + ')' }, lRim );
				var g = el( 'g', { class: 'fw-shop-pb__piece', filter: 'url(#' + id + '-lift)' }, outer );
				if ( c.heap ) {
					var tilt = ( w.deg + 90 + hash( c.key ) % 50 - 25 ).toFixed( 0 );
					el( 'image', { href: c.heap, x: -heapSize / 2, y: -heapSize / 2, width: heapSize, height: heapSize, transform: 'rotate(' + tilt + ')' }, g );
				} else {
					dollop( g, c, heapSize * 0.42, hash( key( c ) ) + slot );
				}
				placed[ key( c ) ] = outer;
				if ( animate ) { land( g, [ { transform: 'translate(0,-14px) scale(1.22)', opacity: 0 }, { transform: 'translate(0,0) scale(.92,.9)', opacity: 1, offset: 0.55 }, { transform: 'scale(1.03,1.04)', offset: 0.78 }, { transform: 'none' } ], 560 ); }
			},
			middle: function ( c, n, animate ) {
				var w = midAt( n );
				var outer = el( 'g', { transform: 'translate(' + w.x + ' ' + w.y + ')' }, lMid );
				var g = el( 'g', { class: 'fw-shop-pb__piece', filter: 'url(#' + id + '-lift)' }, outer );
				dollop( g, c, w.r * SIZE / 72, hash( key( c ) ) + n );
				placed[ key( c ) ] = outer;
				if ( animate ) { land( g, [ { transform: 'scale(.2)', opacity: 0 }, { transform: 'scale(1.12,1.04)', opacity: 1, offset: 0.6 }, { transform: 'scale(.97,1.02)', offset: 0.8 }, { transform: 'none' } ], 600 ); }
			},
			remove: function ( c, animate ) {
				var node = placed[ key( c ) ];
				if ( ! node ) { return; }
				delete placed[ key( c ) ];
				var done = function () {
					[].forEach.call( node.querySelectorAll( '[mask]' ), function ( i ) { var m = svg.getElementById( i.getAttribute( 'mask' ).slice( 5, -1 ) ); if ( m ) { m.remove(); } } );
					node.remove();
				};
				var piece = node.firstElementChild || node;
				if ( animate && ! still() && piece.animate ) {
					piece.animate( [ { opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translate(0,-10px) scale(1.15)' } ], { duration: 320, easing: 'ease-in', fill: 'forwards' } ).finished.then( done );
				} else { done(); }
			},
			clear: function () {
				[].forEach.call( defs.querySelectorAll( 'mask' ), function ( m ) { m.remove(); } );
				lFill.textContent = ''; lRim.textContent = ''; lMid.textContent = '';
				placed = {};
				bowlEl.classList.remove( 'has-fill' );
			},
			toScreen: function ( x, y ) {
				var m = svg.getScreenCTM(), pt = svg.createSVGPoint();
				pt.x = x; pt.y = y;
				var s = pt.matrixTransform( m );
				return { x: s.x, y: s.y };
			},
			scale: function () { return svg.getScreenCTM().a; },
		};

		/* ---------- the bouquet: stems fanned in a wrap, seen from the front ----------
		   A 460 × 520 stage (scaled to fit): the wrap's back, the stems, the wrap's front fold. Every stem is
		   a tall cut-out that pivots at the tie point; flowers take the front and centre places, the "behind"
		   group (greenery) the back and outer ones, and the fan widens as stems are added. */
		function makeVase() {
			var W = 460, H = 520, px = BQ.px / 100 * W, py = BQ.py / 100 * H, len = BQ.len / 100 * H, foot = len * 0.153, MAXD = 24, seq = 0;
			var pad = bowlEl.querySelector( '.fw-shop-pb__pad' ), box = bowlEl.querySelector( '.fw-shop-pb__stems' ), list = [];
			function fit() { pad.style.transform = 'scale(' + ( bowlEl.clientWidth / W ).toFixed( 4 ) + ')'; }
			fit();
			if ( window.ResizeObserver ) { new ResizeObserver( fit ).observe( bowlEl ); } else { window.addEventListener( 'resize', fit ); }
			function make( c, animate, seed ) {
				var d = document.createElement( 'div' ), im = document.createElement( 'img' );
				d.className = 'fw-shop-pb__st' + ( animate && ! still() ? ' is-new' : '' );
				d.style.left = px + 'px';
				d.style.top = py + 'px';
				d.style.setProperty( '--fw-shop-pb-d', -( ( hash( key( c ) ) + seed * 7 ) % 50 ) / 10 + 's' );
				im.src = c.heap || c.img;
				im.alt = '';
				im.draggable = false;
				im.style.height = len + 'px';
				im.style.bottom = -foot + 'px';
				im.style.transformOrigin = '50% calc(100% - ' + foot.toFixed( 1 ) + 'px)';
				d.appendChild( im );
				box.appendChild( d );
				return d;
			}
			function drawn() { return list.filter( function ( x ) { return x.el; } ); }
			function layout() {
				var on = drawn(), n = on.length, slots = [];
				bowlEl.classList.toggle( 'has-fill', list.length > 0 );
				if ( ! n ) { return; }
				var A = Math.min( BQ.spread, 14 + n * 2.2 ), sc = n > 8 ? Math.max( 0.8, 1 - ( n - 8 ) * 0.012 ) : 1;
				var row = function ( cnt, span, dy, z, front ) {
					for ( var k = 0; k < cnt; k++ ) {
						var t = cnt === 1 ? 0 : k / ( cnt - 1 ) * 2 - 1;
						slots.push( { ang: t * span, dy: dy + Math.abs( t ) * 6, z: z + Math.round( ( 1 - Math.abs( t ) ) * 20 ), front: front } );
					}
				};
				if ( n <= 6 ) { var nb = Math.ceil( n * 0.55 ); row( nb, A, 0, 1, 0 ); row( n - nb, A * 0.72, 46, 40, 1 ); }
				else { var b3 = Math.round( n * 0.4 ), m3 = Math.round( n * 0.35 ); row( b3, A, -18, 1, 0 ); row( m3, A * 0.82, 24, 40, 1 ); row( n - b3 - m3, A * 0.58, 60, 80, 2 ); }
				// The best places first: the front row, centre outwards.
				slots.sort( function ( a, b ) { return ( b.front - a.front ) || Math.abs( a.ang ) - Math.abs( b.ang ); } );
				var behind = function ( x ) { return x.c.g.i === BQ.behind; };
				on.filter( function ( x ) { return ! behind( x ); } ).concat( on.filter( behind ).reverse() ).forEach( function ( x, pos ) {
					var s = slots[ pos ], jit = ( ( x.seed * 37 ) % 7 - 3 ) * 0.6;
					x.el.style.transform = 'rotate(' + ( s.ang + jit ).toFixed( 1 ) + 'deg) translateY(' + s.dy.toFixed( 1 ) + 'px) scale(' + sc.toFixed( 3 ) + ')';
					x.el.style.zIndex = s.z;
				} );
			}
			return {
				add: function ( c, animate ) {
					var seed = seq++;
					list.push( { c: c, seed: seed, el: drawn().length < MAXD ? make( c, animate, seed ) : null } );
					layout();
				},
				remove: function ( c, animate ) {
					for ( var i = list.length - 1; i >= 0; i-- ) {
						if ( list[ i ].c !== c ) { continue; }
						var e = list.splice( i, 1 )[0].el;
						if ( e && animate && ! still() ) { e.classList.add( 'is-out' ); setTimeout( function () { e.remove(); }, 320 ); } else if ( e ) { e.remove(); }
						break;
					}
					// A stem that was past the drawn limit takes the free place.
					list.forEach( function ( x ) { if ( ! x.el && drawn().length < MAXD ) { x.el = make( x.c, false, x.seed ); } } );
					layout();
				},
				clear: function () { box.textContent = ''; list = []; layout(); },
				fill: function () {},
				// Where a picked stem flies to: the middle of the bouquet, on screen.
				target: function () { var r = bowlEl.getBoundingClientRect(), k = r.width / W; return { x: r.left + px * k, y: r.top + ( py - len * 0.55 ) * k }; },
			};
		}
		if ( BQ ) { bowl = makeVase(); }

		/* ---------- the builder ---------- */
		var tray = panel.querySelector( '.fw-shop-pb__tray' ), hint = panel.querySelector( '.fw-shop-pb__hint' );
		var tabs = [].slice.call( panel.querySelectorAll( '.fw-shop-pb__step' ) );
		var undoBtn = panel.querySelector( '.fw-shop-pb__undo' ), addBtn = panel.querySelector( '.fw-shop-pb__add' ), priceEl = panel.querySelector( '.fw-shop-pb__price' );
		var state;
		function fresh() { state = { step: 0, fill: null, slots: [], mid: [], units: [], history: [], busy: false }; for ( var i = 0; i < Math.max( SLOTS, data.rim || 0 ); i++ ) { state.slots.push( null ); } }
		fresh();

		function chosen( g ) {
			if ( BQ ) { return state.units.filter( function ( c ) { return c.g === g; } ); }
			if ( g.role === 'fill' ) { return state.fill ? [ state.fill ] : []; }
			if ( g.role === 'middle' ) { return state.mid.slice(); }
			return state.slots.filter( function ( c ) { return c && c.g === g; } );
		}
		function groupCost( g ) {
			var ps = chosen( g ).map( function ( c ) { return c.price; } ).sort( function ( a, b ) { return b - a; } );
			return ps.slice( g.free || 0 ).reduce( function ( s, p ) { return s + p; }, 0 );
		}
		function total() { return data.price + GROUPS.reduce( function ( s, g ) { return s + groupCost( g ); }, 0 ); }
		function missing( except ) { return GROUPS.filter( function ( g ) { return g !== except && chosen( g ).length < g.min; } )[0]; }
		function ready() { return ! data.out && ! missing( null ); }
		function needsFill( g ) { return FILL && g !== FILL && ! state.fill; }

		function openLid() { if ( lid ) { lid.classList.add( 'is-off' ); } }
		function closeLid() { if ( lid ) { lid.classList.remove( 'is-off' ); } }
		if ( lid ) { lid.addEventListener( 'click', openLid ); }

		function showStep( i, focus ) {
			state.step = i;
			var g = GROUPS[ i ];
			tabs.forEach( function ( t, ti ) { var on = ti === i; t.classList.toggle( 'is-on', on ); t.setAttribute( 'aria-selected', on ? 'true' : 'false' ); } );
			tray.textContent = '';
			g.choices.forEach( function ( c, ci ) {
				var b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'fw-shop-pb__dish' + ( c.out ? ' is-out' : '' );
				b.setAttribute( 'data-key', key( c ) );
				b.style.setProperty( '--i', ci );
				if ( c.out ) { b.disabled = true; }
				b.innerHTML = '<span class="fw-shop-pb__pot">' + ( c.img ? '<img src="' + esc( c.img ) + '" alt="" width="200" height="200" draggable="false" loading="lazy">' : '' ) + ( BQ ? '<b class="fw-shop-pb__n" aria-hidden="true"></b>' : '' ) + '</span>' +
					'<span class="fw-shop-pb__name">' + esc( c.label ) + '</span>' +
					'<span class="fw-shop-pb__cost">' + ( c.out ? esc( T.soldout ) : ( c.price ? '+' + money( c.price ) : esc( T.included ) ) ) + '</span>';
				if ( BQ ) {
					// A bouquet's dish sits in a cell with a − button that takes one stem out.
					var cell = document.createElement( 'div' ), less = document.createElement( 'button' );
					cell.className = 'fw-shop-pb__cell';
					less.type = 'button';
					less.className = 'fw-shop-pb__less';
					less.setAttribute( 'data-key', key( c ) );
					less.setAttribute( 'aria-label', fmt( T.less, c.label ) );
					less.textContent = '\u2212';
					cell.appendChild( b );
					cell.appendChild( less );
					tray.appendChild( cell );
				} else { tray.appendChild( b ); }
			} );
			refresh();
			if ( focus ) { var f = tray.querySelector( '.fw-shop-pb__dish:not(:disabled)' ); if ( f ) { f.focus( { preventScroll: true } ); } }
		}
		tabs.forEach( function ( t, i ) { t.addEventListener( 'click', function () { showStep( i ); } ); } );

		function refresh() {
			var g = GROUPS[ state.step ], have = chosen( g ), one = g.max === 1;
			[].forEach.call( tray.querySelectorAll( '.fw-shop-pb__dish' ), function ( d ) {
				var c = ITEM[ d.getAttribute( 'data-key' ) ], isIn = have.indexOf( c ) > -1;
				var n = have.filter( function ( x ) { return x === c; } ).length;
				d.classList.toggle( 'is-in', isIn );
				d.classList.toggle( 'is-full', ! one && have.length >= g.max && ( ! isIn || ( BQ && g.repeat ) ) );
				d.setAttribute( 'aria-pressed', isIn ? 'true' : 'false' );
				var label = c.label + ( c.price ? ', +' + money( c.price ) : '' );
				d.setAttribute( 'aria-label', BQ && g.repeat && n ? fmt( T.count, label, n ) : ( isIn ? fmt( T.inside, c.label ) : label ) );
				if ( BQ ) {
					var nEl = d.querySelector( '.fw-shop-pb__n' );
					if ( nEl ) { nEl.textContent = n > 1 || g.repeat ? n : '\u2713'; }
					d.parentNode.classList.toggle( 'is-in', isIn );
				}
			} );
			var left = g.max - have.length, h;
			if ( needsFill( g ) ) { h = esc( fmt( T.first, FILL.name.toLowerCase() ) ); }
			else if ( have.length && ! one ) { h = left ? esc( fmt( T.chosen, have.length, left ) ) : esc( T.most ); }
			else { h = esc( g.rule ); }
			var need = ( ! FILL || state.fill ) && missing( g );
			if ( need ) { h += ' <span class="fw-shop-pb__need">' + esc( fmt( T.need, need.name.toLowerCase() ) ) + '</span>'; }
			hint.innerHTML = h;
			tabs.forEach( function ( t, i ) { t.classList.toggle( 'is-done', chosen( GROUPS[ i ] ).length > 0 ); } );
			undoBtn.disabled = ! state.history.length || state.busy;
			addBtn.disabled = ! ready() || state.busy;
			var txt = money( total() );
			if ( priceEl.textContent !== txt ) {
				priceEl.textContent = txt;
				priceEl.classList.remove( 'is-tick' );
				void priceEl.offsetWidth;
				priceEl.classList.add( 'is-tick' );
			}
		}

		function fly( fromEl, to, size, then ) {
			var img = fromEl && fromEl.querySelector( 'img' );
			if ( still() || ! img ) { return then(); }
			var r = img.getBoundingClientRect(), f = img.cloneNode();
			f.className = 'fw-shop-pb-fly';
			f.removeAttribute( 'loading' );
			f.style.left = r.left + 'px'; f.style.top = r.top + 'px'; f.style.width = r.width + 'px'; f.style.height = r.height + 'px';
			document.body.appendChild( f );
			var dx = to.x - ( r.left + r.width / 2 ), dy = to.y - ( r.top + r.height / 2 ), k = size / r.width;
			f.animate( [
				{ transform: 'translate(0,0) scale(1) rotate(0)' },
				{ transform: 'translate(' + dx * 0.5 + 'px,' + ( dy * 0.5 - 90 ) + 'px) scale(' + ( 1 + k ) / 2 * 1.1 + ') rotate(-20deg)', offset: 0.5 },
				{ transform: 'translate(' + dx + 'px,' + dy + 'px) scale(' + k + ') rotate(-35deg)', opacity: 0.2 },
			], { duration: 520, easing: 'cubic-bezier(.45,0,.3,1)' } ).finished.then( function () { f.remove(); then(); } );
		}
		function changed() { fire( root, 'fw-shop-builder-change', { picks: picks(), ready: ready() } ); }

		function pick( k, dishEl, dropped ) {
			var c = ITEM[ k ], g = c.g, have = chosen( g ), from = dropped ? null : dishEl;
			if ( c.out || state.busy ) { return; }
			if ( needsFill( g ) ) { showStep( FILL.i, true ); hint.innerHTML = esc( fmt( T.first, FILL.name.toLowerCase() ) ); return; }
			openLid();
			if ( BQ ) {
				// A group with counts adds another stem; otherwise a second tap takes it out again.
				if ( have.indexOf( c ) > -1 && ! g.repeat && g.max !== 1 ) { return take( c, true ); }
				if ( g.max === 1 && have.length ) { if ( have[0] === c ) { return; } take( have[0], true ); }
				else if ( have.length >= g.max ) { hint.innerHTML = esc( T.most ); return; }
				state.history.push( { kind: 'add', c: c } );
				state.units.push( c );
				fly( from, bowl.target(), 70, function () { bowl.add( c, true ); } );
				refresh(); changed();
				return;
			}
			if ( have.indexOf( c ) > -1 && g.max !== 1 ) { return take( c, true ); }
			if ( g.role === 'fill' ) {
				if ( state.fill === c ) { return; }
				var first = ! state.fill;
				state.history.push( { kind: 'fill', prev: state.fill } );
				state.fill = c;
				fly( from, bowl.toScreen( 0, 0 ), bowl.scale() * 120, function () {
					bowl.fill( c, true );
					if ( first && data.next && GROUPS[ g.i + 1 ] ) { showStep( g.i + 1 ); } else { refresh(); }
				} );
				refresh(); changed();
				return;
			}
			if ( g.max === 1 && have.length ) { take( have[0], true ); }
			else if ( have.length >= g.max ) { hint.innerHTML = esc( T.most ); return; }
			var advance = data.next && g.i === 0 && have.length + 1 >= g.max && GROUPS[ 1 ];
			state.history.push( { kind: 'add', c: c } );
			if ( g.role === 'middle' ) {
				state.mid.push( c );
				var n = state.mid.length - 1, w = midAt( n );
				fly( from, bowl.toScreen( w.x, w.y ), bowl.scale() * 36, function () { bowl.middle( c, n, true ); } );
			} else {
				var slot = state.slots.indexOf( null );
				state.slots[ slot ] = c;
				var s = slotAt( slot % SLOTS, k );
				fly( from, bowl.toScreen( s.x, s.y ), bowl.scale() * heapSize * 0.75, function () { bowl.rim( c, slot, true ); } );
			}
			if ( advance ) { showStep( 1 ); } else { refresh(); }
			changed();
		}
		function take( c, record ) {
			if ( BQ ) {
				var u = state.units.lastIndexOf( c );
				if ( u < 0 ) { return; }
				state.units.splice( u, 1 );
			} else if ( c.g.role === 'middle' ) {
				var at = state.mid.indexOf( c );
				state.mid.splice( at, 1 );
				// The dollops after it move up one place: redraw them where they now belong.
				state.mid.slice( at ).forEach( function ( m, j ) { bowl.remove( m, false ); bowl.middle( m, at + j, false ); } );
			} else { state.slots[ state.slots.indexOf( c ) ] = null; }
			if ( record ) { state.history.push( { kind: 'remove', c: c } ); }
			bowl.remove( c, true );
			refresh(); changed();
		}
		function put( c ) {
			if ( BQ ) { state.units.push( c ); bowl.add( c, true ); }
			else if ( c.g.role === 'middle' ) { state.mid.push( c ); bowl.middle( c, state.mid.length - 1, true ); }
			else { var slot = state.slots.indexOf( null ); state.slots[ slot ] = c; bowl.rim( c, slot, true ); }
		}
		undoBtn.addEventListener( 'click', function () {
			var h = state.history.pop();
			if ( ! h ) { return; }
			if ( h.kind === 'fill' ) { state.fill = h.prev; bowl.fill( h.prev, true ); }
			else if ( h.kind === 'add' ) { take( h.c, false ); }
			else { put( h.c ); }
			refresh(); changed();
		} );

		/* tap a dish, or drag it into the container */
		var drag = null;
		tray.addEventListener( 'pointerdown', function ( e ) {
			var d = e.target.closest( '.fw-shop-pb__dish' );
			if ( ! d || d.disabled || d.classList.contains( 'is-full' ) || e.button ) { return; }
			drag = { d: d, x: e.clientX, y: e.clientY, on: false, ghost: null, over: false };
		} );
		tray.addEventListener( 'pointermove', function ( e ) {
			if ( ! drag ) { return; }
			var dx = e.clientX - drag.x, dy = e.clientY - drag.y;
			if ( ! drag.on && Math.hypot( dx, dy ) > 8 ) {
				// A sideways swipe on a phone scrolls the tray instead.
				if ( e.pointerType === 'touch' && Math.abs( dx ) > Math.abs( dy ) * 1.2 ) { drag = null; return; }
				var img = drag.d.querySelector( 'img' );
				if ( ! img ) { drag = null; return; }
				drag.on = true;
				try { drag.d.setPointerCapture( e.pointerId ); } catch ( er ) {}
				var r = img.getBoundingClientRect();
				drag.ghost = img.cloneNode();
				drag.ghost.className = 'fw-shop-pb-fly is-held';
				drag.ghost.style.left = r.left + 'px'; drag.ghost.style.top = r.top + 'px'; drag.ghost.style.width = r.width + 'px'; drag.ghost.style.height = r.height + 'px';
				document.body.appendChild( drag.ghost );
				drag.d.classList.add( 'is-dragging' );
			}
			if ( drag.on ) {
				drag.ghost.style.translate = dx + 'px ' + dy + 'px';
				var b = bowlEl.getBoundingClientRect();
				drag.over = Math.hypot( e.clientX - ( b.left + b.width / 2 ), e.clientY - ( b.top + b.height / 2 ) ) < b.width * 0.42;
				bowlEl.classList.toggle( 'is-over', drag.over );
			}
		} );
		function endDrag( e ) {
			if ( ! drag ) { return; }
			var d = drag;
			drag = null;
			d.d.classList.remove( 'is-dragging' );
			bowlEl.classList.remove( 'is-over' );
			if ( ! d.on ) { if ( e.type === 'pointerup' ) { pick( d.d.getAttribute( 'data-key' ), d.d ); } return; }
			if ( d.over ) {
				d.ghost.animate( [ { scale: '1.15', opacity: 1 }, { scale: '.5', opacity: 0 } ], { duration: 220, fill: 'forwards' } ).finished.then( function () { d.ghost.remove(); } );
				pick( d.d.getAttribute( 'data-key' ), d.d, true );
			} else {
				d.ghost.animate( [ { translate: d.ghost.style.translate }, { translate: '0 0' } ], { duration: 300, easing: 'cubic-bezier(.3,1.4,.6,1)', fill: 'forwards' } ).finished.then( function () { d.ghost.remove(); } );
			}
		}
		tray.addEventListener( 'pointerup', endDrag );
		tray.addEventListener( 'pointercancel', endDrag );
		// The − on a bouquet's dish takes one stem of it out.
		tray.addEventListener( 'click', function ( e ) {
			var l = e.target.closest( '.fw-shop-pb__less' );
			if ( l && ! state.busy ) { take( ITEM[ l.getAttribute( 'data-key' ) ], true ); }
		} );
		// Keyboard: a dish is a button, so Enter and Space give a click with no pointer.
		tray.addEventListener( 'click', function ( e ) {
			var d = e.target.closest( '.fw-shop-pb__dish' );
			if ( d && e.detail === 0 ) { pick( d.getAttribute( 'data-key' ), d ); }
		} );

		/* ---------- add it to the cart ---------- */
		function picks() {
			var out = {};
			GROUPS.forEach( function ( g ) {
				var have = chosen( g );
				if ( have.length ) { out[ g.key ] = {}; have.forEach( function ( c ) { out[ g.key ][ c.key ] = ( out[ g.key ][ c.key ] || 0 ) + 1; } ); }
			} );
			return out;
		}
		function cartBtn() { return document.querySelector( '.fw-shop-hcart__btn' ); }
		function setCount( n ) {
			if ( typeof n === 'undefined' ) { return; }
			[].forEach.call( document.querySelectorAll( '[data-fw-shop-count]' ), function ( e ) { e.textContent = n; e.setAttribute( 'data-n', n ); } );
			document.dispatchEvent( new CustomEvent( 'fw-shop-cart-changed', { detail: { count: n } } ) );
			var box = document.querySelector( '[data-fw-shop-hcart]' ) || document.querySelector( '.fw-shop-hcart' );
			if ( box ) { box.classList.remove( 'is-bump' ); void box.offsetWidth; box.classList.add( 'is-bump' ); }
		}
		function seen( e ) { var r = e && e.getBoundingClientRect(); return r && r.width && r.bottom > 0 && r.top < window.innerHeight; }

		addBtn.addEventListener( 'click', function () {
			if ( addBtn.disabled ) { return; }
			state.busy = true;
			refresh();
			addBtn.classList.add( 'is-busy' );
			var p = picks(), sent = api( 'cart/add', { variant: data.variant, qty: 1, addons: p } );
			closeLid();
			setTimeout( function () {
				sent.then( function ( res ) {
					addBtn.classList.remove( 'is-busy' );
					state.busy = false;
					if ( ! res || ! res.ok ) { openLid(); refresh(); say( ( res && res.message ) || T.failed, 4000 ); return; }
					var cost = typeof res.total === 'number' ? money( res.total ) : money( total() );
					var done = function () {
						setCount( res.count );
						say( fmt( T.added, cost ) );
						fire( root, 'fw-shop-cart-added', { line: res.line, count: res.count, variant: data.variant, picks: p } );
						bowl.clear(); fresh(); begin(); showStep( 0 );
						var c = cartBtn();
						if ( data.after === 'open' && seen( c ) && c.getAttribute( 'aria-expanded' ) !== 'true' ) { c.click(); }
					};
					var to = cartBtn();
					if ( still() || ! seen( to ) ) { return done(); }
					var b = bowlEl.getBoundingClientRect(), t = to.getBoundingClientRect();
					bowlEl.animate( [ { transform: 'none' }, { transform: 'translate(' + ( t.left + t.width / 2 - b.left - b.width / 2 ) + 'px,' + ( t.top + t.height / 2 - b.top - b.height / 2 ) + 'px) scale(.06) rotate(-30deg)', opacity: 0.4 } ], { duration: 700, easing: 'cubic-bezier(.5,0,.3,1)' } )
						.finished.then( function () {
							done();
							bowlEl.animate( [ { transform: 'scale(.85)', opacity: 0 }, { transform: 'none', opacity: 1 } ], { duration: 450, easing: 'cubic-bezier(.2,.8,.2,1)' } );
						} );
				} );
			}, still() || ! lid ? 0 : 750 );
		} );

		/* On phones the Add to cart bar stays at the bottom only while the builder is on screen. */
		if ( 'IntersectionObserver' in window ) {
			// The phone bar turns fixed while the builder is in view; its holder keeps the bar's height so
			// nothing in the page moves when it lifts out (layout shift).
			var dock = panel.querySelector( '.fw-shop-pb__dock' ), acts = panel.querySelector( '.fw-shop-pb__actions' );
			new IntersectionObserver( function ( es ) { es.forEach( function ( en ) {
				if ( en.isIntersecting && dock && acts && ! root.classList.contains( 'is-inview' ) ) { dock.style.minHeight = acts.offsetHeight + 'px'; }
				root.classList.toggle( 'is-inview', en.isIntersecting );
			} ); }, { threshold: 0.15 } ).observe( root );
		}

		/* A bouquet can open with stems already in it ("start with"); they are not in the Undo history. */
		function begin() {
			if ( ! BQ || ! BQ.start ) { return; }
			BQ.start.forEach( function ( s ) {
				var c = ITEM[ s[0] ];
				for ( var i = 0; c && i < s[1] && chosen( c.g ).length < c.g.max; i++ ) { state.units.push( c ); bowl.add( c, false ); }
			} );
		}
		begin();
		showStep( 0 );
	}

	function scan() { [].forEach.call( document.querySelectorAll( '[data-fw-shop-pb]' ), init ); }
	if ( document.readyState === 'loading' ) { document.addEventListener( 'DOMContentLoaded', scan ); } else { scan(); }
	window.fwShopBuilderScan = scan;
} )();
