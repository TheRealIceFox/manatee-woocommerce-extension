( function () {
	const settings = window.wc && window.wc.wcSettings
		? window.wc.wcSettings.getSetting( 'manatee_bitcoin_data', {} )
		: {};

	const label = settings.title || 'Bitcoin';
	const description = settings.description || 'Pay securely with Bitcoin.';

	const Content = function () {
		return window.wp.element.createElement( 'span', {
			dangerouslySetInnerHTML: { __html: description },
		} );
	};

	if ( window.wc && window.wc.wcBlocksRegistry ) {
		window.wc.wcBlocksRegistry.registerPaymentMethod( {
			name: 'manatee_bitcoin',
			label: window.wp.htmlEntities.decodeEntities( label ),
			content: window.wp.element.createElement( Content, null ),
			edit: window.wp.element.createElement( Content, null ),
			canMakePayment: function () {
				return true;
			},
			ariaLabel: window.wp.htmlEntities.decodeEntities( label ),
			supports: {
				features: [ 'products' ],
			},
		} );
	}
}() );

