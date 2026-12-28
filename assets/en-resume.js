/**
 * EN Application Resume: browser side.
 *
 * 1. When the applicant moves forward past the email question (Conversational Forms'
 *    `gfcf/conversational/navigate/next` event), fetch a Gravity Forms Zero Spam token and ask GPASC
 *    to save. That one save carries `en_resume_send=1` plus the token; the server decides whether to
 *    send the resume email.
 * 2. Every GPASC save carries `gfcf_save_index` (the current question), so a resumed application
 *    opens where the applicant left off.
 */
( function ( window, document ) {
	'use strict';

	var config = window.enResume || { forms: {} };
	var states = {};

	// Same field selector Conversational Forms uses to build its list of steps.
	var CF_FIELD_SELECTOR =
		'.gfield:not(.gfield_visibility_hidden, .gfield--type-hidden, .gfield--type-submit, .gform_hidden, .spacer, .gfield--input-type-hiddenproduct, .gfield--type-honeypot):not(.form_saved_message_emailform .gfield)';

	function formConfig( formId ) {
		return config.forms && config.forms[ formId ] ? config.forms[ formId ] : null;
	}

	function state( formId ) {
		if ( ! states[ formId ] ) {
			states[ formId ] = {
				sentFor: '', // Email the server last received a trigger for (successful save).
				pendingFor: '', // Email a trigger is being prepared or carried for.
				armed: null, // { email, token } waiting for the next GPASC save.
				carrying: null, // Trigger attached to the save in flight.
				token: null,
				tokenExpires: 0,
			};
		}
		return states[ formId ];
	}

	function formIdFromElement( el ) {
		var form = el && el.closest ? el.closest( 'form[id^="gform_"]' ) : null;
		if ( ! form ) {
			return 0;
		}
		var id = parseInt( form.id.replace( 'gform_', '' ), 10 );
		return isNaN( id ) ? 0 : id;
	}

	function emailValue( formId, fieldId ) {
		var input = document.getElementById( 'input_' + formId + '_' + fieldId );
		return input && typeof input.value === 'string' ? input.value.trim().toLowerCase() : '';
	}

	function looksLikeEmail( value ) {
		return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value );
	}

	function fetchZeroSpamToken( formId ) {
		var s = state( formId );
		var now = Math.floor( Date.now() / 1000 );

		if ( s.token && s.tokenExpires - 60 > now ) {
			return Promise.resolve( s.token );
		}

		var body = new FormData();
		body.append( 'action', 'gf_zero_spam_token' );
		body.append( 'form_id', String( formId ) );

		return fetch( config.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.ok ? response.json() : null;
			} )
			.then( function ( data ) {
				if ( ! data || ! data.token ) {
					return null;
				}
				s.token = data.token;
				s.tokenExpires = parseInt( data.expires, 10 ) || now + 600;
				return s.token;
			} )
			.catch( function () {
				return null;
			} );
	}

	function requestGpascSave( formId ) {
		// GPASC saves when a change event fires on the form element itself.
		if ( window.jQuery ) {
			window.jQuery( '#gform_' + formId ).trigger( 'change' );
		}
	}

	function arm( formId, email ) {
		var s = state( formId );
		s.pendingFor = email;

		fetchZeroSpamToken( formId ).then( function ( token ) {
			if ( ! token ) {
				s.pendingFor = '';
				return;
			}
			s.armed = { email: email, token: token };
			requestGpascSave( formId );
		} );
	}

	function onNavigateNext( event ) {
		var target = event && event.detail ? event.detail.target : null;
		var formId = formIdFromElement( target );
		var cfg = formConfig( formId );

		if ( ! cfg ) {
			return;
		}

		var emailField = document.getElementById( 'field_' + formId + '_' + cfg.emailField );
		if ( ! emailField || emailField === target ) {
			return;
		}

		// Only once the applicant is past the email question.
		if ( ! ( emailField.compareDocumentPosition( target ) & Node.DOCUMENT_POSITION_FOLLOWING ) ) {
			return;
		}

		var email = emailValue( formId, cfg.emailField );
		var s = state( formId );

		if ( ! looksLikeEmail( email ) || email === s.sentFor || email === s.pendingFor ) {
			return;
		}

		arm( formId, email );
	}

	/**
	 * Index of the active question in Conversational Forms' step list (its activeIds), worked out from
	 * the DOM the same way Conversational Forms does.
	 */
	function currentQuestionIndex( formId ) {
		var form = document.getElementById( 'gform_' + formId );
		if ( ! form ) {
			return -1;
		}

		var active = form.querySelector( '.gfield.active-step' );
		if ( ! active ) {
			return -1;
		}

		var steps = Array.prototype.filter.call( form.querySelectorAll( CF_FIELD_SELECTOR ), function ( field ) {
			return (
				! field.getAttribute( 'data-gfcf-hidden' ) &&
				field.getAttribute( 'data-conditional-logic' ) !== 'hidden' &&
				! ( field.parentElement && field.parentElement.closest( '.gfield--type-repeater' ) )
			);
		} );

		return steps.indexOf( active );
	}

	function filterSaveData( data, instance ) {
		var formId = instance && instance.formId ? parseInt( instance.formId, 10 ) : 0;
		if ( ! formConfig( formId ) || ! data || typeof data.set !== 'function' ) {
			return data;
		}

		var index = currentQuestionIndex( formId );
		if ( index > 0 ) {
			data.set( 'gfcf_save_index', String( index ) );
		}

		var s = state( formId );
		if ( s.armed && ! s.carrying ) {
			data.set( 'en_resume_send', '1' );
			data.set( 'gf_zero_spam_token', s.armed.token );
			s.carrying = s.armed;
			s.armed = null;
		}

		return data;
	}

	function onSaveFinished( formId, instance, result ) {
		var s = state( parseInt( formId, 10 ) );
		if ( ! s.carrying ) {
			return;
		}

		if ( result && result.success ) {
			s.sentFor = s.carrying.email;
		}

		// On failure, clearing pendingFor lets the next advance try again.
		s.pendingFor = '';
		s.carrying = null;
	}

	function registerGformHooks() {
		if ( ! window.gform || typeof window.gform.addFilter !== 'function' ) {
			return false;
		}
		window.gform.addFilter( 'gpasc_auto_save_form_data', filterSaveData );
		window.gform.addAction( 'gpasc_auto_save_finished', onSaveFinished );
		return true;
	}

	document.addEventListener( 'gfcf/conversational/navigate/next', onNavigateNext );

	if ( ! registerGformHooks() ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			if ( ! registerGformHooks() ) {
				window.addEventListener( 'load', registerGformHooks );
			}
		} );
	}
} )( window, document );
