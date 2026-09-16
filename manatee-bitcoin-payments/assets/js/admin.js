(function () {
	'use strict';

	const messages = window.manateeAdminSettings || {};
	const fields = [
		{
			id: 'woocommerce_manatee_bitcoin_api_key',
			show: messages.showApiKey || 'Show API key',
			hide: messages.hideApiKey || 'Hide API key',
		},
		{
			id: 'woocommerce_manatee_bitcoin_xmr_api_key',
			show: messages.showApiKey || 'Show API key',
			hide: messages.hideApiKey || 'Hide API key',
		},
		{
			id: 'woocommerce_manatee_bitcoin_webhook_secret',
			show: messages.showWebhookSecret || 'Show webhook secret',
			hide: messages.hideWebhookSecret || 'Hide webhook secret',
		},
		{
			id: 'woocommerce_manatee_bitcoin_xmr_webhook_secret',
			show: messages.showWebhookSecret || 'Show webhook secret',
			hide: messages.hideWebhookSecret || 'Hide webhook secret',
		},
	];

	fields.forEach(function (field) {
		const input = document.getElementById(field.id);
		if (!input || input.dataset.manateeRevealReady === 'true') {
			return;
		}

		const wrapper = document.createElement('span');
		wrapper.className = 'manatee-secret-field';
		input.parentNode.insertBefore(wrapper, input);
		wrapper.appendChild(input);

		const button = document.createElement('button');
		button.type = 'button';
		button.className = 'button manatee-secret-toggle';
		button.setAttribute('aria-controls', field.id);
		button.setAttribute('aria-pressed', 'false');
		button.setAttribute('aria-label', field.show);
		button.title = field.show;

		const icon = document.createElement('span');
		icon.className = 'dashicons dashicons-visibility';
		icon.setAttribute('aria-hidden', 'true');
		button.appendChild(icon);
		wrapper.appendChild(button);

		button.addEventListener('click', function () {
			const reveal = input.type === 'password';
			const label = reveal ? field.hide : field.show;

			input.type = reveal ? 'text' : 'password';
			button.setAttribute('aria-pressed', reveal ? 'true' : 'false');
			button.setAttribute('aria-label', label);
			button.title = label;
			icon.className = reveal ? 'dashicons dashicons-hidden' : 'dashicons dashicons-visibility';
		});

		input.dataset.manateeRevealReady = 'true';
	});
})();
