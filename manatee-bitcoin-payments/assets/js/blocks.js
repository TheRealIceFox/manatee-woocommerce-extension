( function () {
	const wc = window.wc || {};
	const wp = window.wp || {};
	const settings = wc.wcSettings
		? wc.wcSettings.getSetting( 'manatee_bitcoin_data', {} )
		: {};

	const label = settings.title || 'Pay with crypto';
	const description = settings.description || 'Choose Bitcoin or Bitcoin Cash.';
	const assets = Array.isArray( settings.assets ) ? settings.assets : [];
	const chooseLabel = settings.chooseLabel || 'Choose a cryptocurrency';
	const supports = settings.supports || [ 'products' ];
	const decodeEntities = wp.htmlEntities && wp.htmlEntities.decodeEntities
		? wp.htmlEntities.decodeEntities
		: function ( value ) {
			return value;
		};
	const createElement = wp.element && wp.element.createElement
		? wp.element.createElement
			: null;
	const useEffect = wp.element && wp.element.useEffect ? wp.element.useEffect : null;
	const useState = wp.element && wp.element.useState ? wp.element.useState : null;

	const Content = function ( props ) {
		const initialAsset = assets.length > 0 ? assets[ 0 ].id : 'btc';
		const state = useState ? useState( initialAsset ) : [ initialAsset, function () {} ];
		const selectedAsset = state[ 0 ];
		const setSelectedAsset = state[ 1 ];
		const eventRegistration = props && props.eventRegistration ? props.eventRegistration : {};
		const emitResponse = props && props.emitResponse ? props.emitResponse : {};
		const onPaymentSetup = eventRegistration.onPaymentSetup || eventRegistration.onPaymentProcessing;

		if ( useEffect ) {
			useEffect( function () {
				if ( ! onPaymentSetup ) {
					return undefined;
				}

				return onPaymentSetup( function () {
					return {
						type: emitResponse.responseTypes ? emitResponse.responseTypes.SUCCESS : 'success',
						meta: {
							paymentMethodData: {
								manatee_asset: selectedAsset,
							},
						},
					};
				} );
			}, [ onPaymentSetup, emitResponse.responseTypes, selectedAsset ] );
		}

		const descriptionElement = createElement( 'span', {
			className: 'manatee-blocks-description',
			dangerouslySetInnerHTML: { __html: description },
		} );

		if ( assets.length <= 1 ) {
			const asset = assets[ 0 ];
			return createElement(
				'div',
				{ className: 'manatee-blocks-payment' },
				descriptionElement,
				asset ? createElement( 'p', { className: 'manatee-asset-single' },
					createElement( 'strong', null, decodeEntities( asset.label ) + ' (' + asset.ticker + ')' )
				) : null
			);
		}

		return createElement(
			'div',
			{ className: 'manatee-blocks-payment' },
			descriptionElement,
			createElement(
				'fieldset',
				{ className: 'manatee-asset-selector' },
				createElement( 'legend', null, decodeEntities( chooseLabel ) ),
				assets.map( function ( asset ) {
					return createElement(
						'label',
						{ className: 'manatee-asset-option', key: asset.id },
						createElement( 'input', {
							type: 'radio',
							name: 'manatee_asset',
							value: asset.id,
							checked: selectedAsset === asset.id,
							onChange: function () {
								setSelectedAsset( asset.id );
							},
						} ),
						createElement(
							'span',
							null,
							createElement( 'strong', null, decodeEntities( asset.label ) ),
							createElement( 'small', null, asset.ticker )
						)
					);
				} )
			)
		);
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
