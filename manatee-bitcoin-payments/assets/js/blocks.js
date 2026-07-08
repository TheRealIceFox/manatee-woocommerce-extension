( function () {
	const wc = window.wc || {};
	const wp = window.wp || {};
	const settings = wc.wcSettings
		? wc.wcSettings.getSetting( 'manatee_bitcoin_data', {} )
		: {};

	const label = settings.title || 'Bitcoin';
	const description = settings.description || 'Pay securely with Bitcoin.';
	const supports = settings.supports || [ 'products' ];
	const decodeEntities = wp.htmlEntities && wp.htmlEntities.decodeEntities
		? wp.htmlEntities.decodeEntities
		: function ( value ) {
			return value;
		};
	const createElement = wp.element && wp.element.createElement
		? wp.element.createElement
		: null;

	const Content = function () {
		return createElement( 'span', {
			dangerouslySetInnerHTML: { __html: description },
		} );
	};

	if ( createElement && wc.wcBlocksRegistry && wc.wcBlocksRegistry.registerPaymentMethod ) {
		wc.wcBlocksRegistry.registerPaymentMethod( {
			name: 'manatee_bitcoin',
			paymentMethodId: 'manatee_bitcoin',
			label: decodeEntities( label ),
			content: createElement( Content, null ),
			edit: createElement( Content, null ),
			canMakePayment: function () {
				return true;
			},
			ariaLabel: decodeEntities( label ),
			supports: {
				features: supports,
			},
		} );
	}
}() );
