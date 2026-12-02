/**
 * JS админки плагина EnJoinSport API:
 * кнопки «Проверить подключение» и «Получить токен».
 */
jQuery( function( $ ) {
	'use strict';

	var $result = $( '#ejs-ajax-result' );

	function collectFields() {
		return {
			api_url: $( '#kykpro_ejs_api_url' ).val() || '',
			token: $( '#kykpro_ejs_token' ).val() || '',
			email: $( '#kykpro_ejs_email' ).val() || '',
			password: $( '#kykpro_ejs_password' ).val() || ''
		};
	}

	function showResult( type, message ) {
		$result
			.removeClass( 'ejs-loading ejs-success ejs-error' )
			.addClass( type )
			.text( message );
	}

	function runRequest( action, loadingText, $button, onSuccess ) {
		showResult( 'ejs-loading', loadingText );
		$button.prop( 'disabled', true );

		var data = $.extend(
			{
				action: action,
				nonce: kykproEjsAdmin.nonce
			},
			collectFields()
		);

		$.post( kykproEjsAdmin.ajaxurl, data )
			.done( function( response ) {
				if ( response && response.success ) {
					showResult( 'ejs-success', response.data.message );
					if ( typeof onSuccess === 'function' ) {
						onSuccess( response.data );
					}
				} else {
					var message = ( response && response.data && response.data.message )
						? response.data.message
						: kykproEjsAdmin.i18n.error;
					showResult( 'ejs-error', message );
				}
			} )
			.fail( function() {
				showResult( 'ejs-error', kykproEjsAdmin.i18n.error );
			} )
			.always( function() {
				$button.prop( 'disabled', false );
			} );
	}

	$( '#ejs-test-connection' ).on( 'click', function( event ) {
		event.preventDefault();
		runRequest( 'kykpro_ejs_test_connection', kykproEjsAdmin.i18n.testing, $( this ) );
	} );

	$( '#ejs-get-token' ).on( 'click', function( event ) {
		event.preventDefault();
		runRequest( 'kykpro_ejs_get_token', kykproEjsAdmin.i18n.requesting, $( this ), function( data ) {
			if ( data.token ) {
				$( '#kykpro_ejs_token' ).val( data.token );
			}
		} );
	} );
} );

(() => {
	const guide = document.querySelector('.ejs-guide');
	if (!guide) return;
	guide.addEventListener('click', async event => {
		const button = event.target.closest('.ejs-guide-code button');
		if (!button) return;
		const code = button.parentElement.querySelector('code');
		const status = guide.querySelector('[data-ejs-copy-status]');
		try {
			await navigator.clipboard.writeText(code.textContent);
			button.textContent = 'Скопировано';
			status.textContent = 'Скопировано ' + code.textContent;
		} catch {
			const range = document.createRange();
			range.selectNodeContents(code);
			const selection = window.getSelection();
			selection.removeAllRanges(); selection.addRange(range);
			button.textContent = 'Код выделен';
			status.textContent = 'Код выделен. Используйте команду копирования.';
		}
		window.setTimeout(() => { button.textContent = 'Скопировать'; }, 2200);
	});
})();
