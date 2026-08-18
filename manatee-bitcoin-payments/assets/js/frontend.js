( function () {
	const terminalStatuses = [ 'confirmed', 'expired', 'cancelled', 'failed' ];

	function confirmationText( confirmations ) {
		const count = Number.parseInt( confirmations, 10 ) || 0;
		return count === 1 ? '1 confirmation' : count + ' confirmations';
	}

	function localizeTime( timeElement ) {
		const timestamp = Date.parse( timeElement.dateTime );

		if ( Number.isNaN( timestamp ) || ! window.Intl || ! window.Intl.DateTimeFormat ) {
			return;
		}

		try {
			timeElement.textContent = new window.Intl.DateTimeFormat( undefined, {
				year: 'numeric',
				month: 'long',
				day: 'numeric',
				hour: '2-digit',
				minute: '2-digit',
				hourCycle: 'h23',
			} ).format( new Date( timestamp ) );
		} catch {
			// Keep the server-rendered store-local time when browser formatting is unavailable.
		}
	}

	function updateSection( section, data ) {
		const label = section.querySelector( '[data-manatee-status-label]' );
		const confirmations = section.querySelector( '[data-manatee-confirmations]' );
		const cancelledNotice = section.querySelector( '[data-manatee-order-cancelled-notice]' );
		const cancelledMessage = section.querySelector( '[data-manatee-order-cancelled-message]' );
		const status = data.payment_status || 'pending';
		const orderCancelledAfterPayment = data.order_cancelled_after_payment === true
			|| ( section.dataset.orderCancelledAfterPayment === '1' && [ 'detected', 'confirmed' ].includes( status ) );
		const message = status === 'confirmed'
			? section.dataset.orderCancelledConfirmedText
			: status === 'detected'
				? section.dataset.orderCancelledDetectedText
				: '';

		section.dataset.paymentStatus = status;

		if ( cancelledNotice && cancelledMessage ) {
			cancelledNotice.hidden = ! orderCancelledAfterPayment || ! message;
			if ( orderCancelledAfterPayment && message ) {
				cancelledMessage.textContent = message;
			}
		}

		if ( label && data.status_label ) {
			label.textContent = data.status_label;
		}

		if ( confirmations && Object.prototype.hasOwnProperty.call( data, 'confirmations' ) ) {
			const confirmationCount = Number.parseInt( data.confirmations, 10 ) || 0;
			if ( confirmationCount > 0 ) {
				confirmations.hidden = false;
				confirmations.textContent = data.confirmation_label || confirmationText( confirmationCount );
			} else {
				confirmations.hidden = true;
				confirmations.textContent = '';
			}
		}
	}

	function startPolling( section ) {
		const statusUrl = section.dataset.statusUrl;
		const orderId = section.dataset.orderId;
		const orderKey = section.dataset.orderKey;
		const interval = Number.parseInt( section.dataset.pollInterval, 10 ) || 5000;
		const initialStatus = section.dataset.initialPaymentStatus || 'pending';
		let attempts = 0;

		if ( section.dataset.orderCancelledAfterPayment === '1' ) {
			updateSection( section, {
				payment_status: initialStatus,
				order_cancelled_after_payment: true,
			} );
		}

		if ( terminalStatuses.includes( initialStatus ) || ! statusUrl || ! orderId || ! orderKey || ! window.fetch ) {
			return;
		}

		function poll() {
			const url = new URL( statusUrl, window.location.origin );
			url.searchParams.set( 'order_id', orderId );
			url.searchParams.set( 'key', orderKey );

			window.fetch( url.toString(), {
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
				},
			} )
				.then( function ( response ) {
					if ( ! response.ok ) {
						throw new Error( 'Payment status request failed.' );
					}
					return response.json();
				} )
				.then( function ( data ) {
					attempts += 1;
					updateSection( section, data );

					if ( data.is_terminal || terminalStatuses.includes( data.payment_status ) || attempts >= 360 ) {
						return;
					}

					window.setTimeout( poll, interval );
				} )
				.catch( function () {
					attempts += 1;
					if ( attempts < 360 ) {
						window.setTimeout( poll, interval * 2 );
					}
				} );
		}

		window.setTimeout( poll, interval );
	}

	document.querySelectorAll( '[data-manatee-local-time]' ).forEach( localizeTime );
	document.querySelectorAll( '[data-manatee-payment-status]' ).forEach( startPolling );
}() );
