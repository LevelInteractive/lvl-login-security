/**
 * Draws a QR code as an SVG element, using the vendored qrcode-generator library.
 */
import qrcode from '@lvl-login-security/qrcode-generator';

const SVG_NS = 'http://www.w3.org/2000/svg';

export class QrCode {
	#quietZone;

	/**
	 * @param {number} quietZone Blank border, in modules (the spec asks for 4).
	 */
	constructor( quietZone = 4 ) {
		this.#quietZone = quietZone;
	}

	/**
	 * @param {string} text  Content to encode.
	 * @param {string} label Accessible name for the image.
	 * @return {SVGSVGElement} The QR code.
	 */
	render( text, label ) {
		const qr = qrcode( 0, 'M' );
		qr.addData( text );
		qr.make();

		const count = qr.getModuleCount();
		const offset = this.#quietZone;
		const size = count + offset * 2;
		let path = '';

		for ( let row = 0; row < count; row++ ) {
			for ( let col = 0; col < count; col++ ) {
				if ( qr.isDark( row, col ) ) {
					path += `M${ col + offset } ${ row + offset }h1v1h-1z`;
				}
			}
		}

		const svg = document.createElementNS( SVG_NS, 'svg' );
		svg.setAttribute( 'viewBox', `0 0 ${ size } ${ size }` );
		svg.setAttribute( 'role', 'img' );
		svg.setAttribute( 'aria-label', label );
		svg.setAttribute( 'shape-rendering', 'crispEdges' );

		const background = document.createElementNS( SVG_NS, 'rect' );
		background.setAttribute( 'width', String( size ) );
		background.setAttribute( 'height', String( size ) );
		background.setAttribute( 'fill', '#fff' );

		const modules = document.createElementNS( SVG_NS, 'path' );
		modules.setAttribute( 'd', path );
		modules.setAttribute( 'fill', '#000' );

		svg.append( background, modules );

		return svg;
	}
}
