/**
 * The AI assist of the newsletter send form: subject proposals for the A/B test and the AI review of the edition.
 *
 * The send form part (newsletter/aiassist/send_form_part.tpl) draws its AI controls hidden; this script shows them,
 * asks the view newsletter/ai_assist and draws the answer. A proposal is never put into an input by itself: "Use"
 * fills the first empty subject variant of the A/B test, and is unavailable when every variant holds text.
 *
 * The decisions are plain functions of CjwnlAiAssist (tested without a page); the page wiring is at the end.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package cjw_newsletter
 */
( function ( root )
{
    'use strict';

    var CjwnlAiAssist = {
        /** the name of the subject inputs of the A/B test (statistics part of the send form) */
        SUBJECT_NAME: 'CjwNewsletterStatistics[AbSubject][]',
        AB_NAME: 'CjwNewsletterStatistics[AbTest]',

        /**
         * @param {string[]} values the subject variants B, C, ... as they are
         * @return {number} the index of the first empty one, -1 when none is empty
         */
        firstEmptyIndex: function ( values )
        {
            for ( var i = 0; i < values.length; i++ )
            {
                if ( String( values[i] == null ? '' : values[i] ).trim() === '' )
                    return i;
            }
            return -1;
        },

        /** @return {boolean} "Use" is unavailable: no variant is empty */
        useDisabled: function ( values )
        {
            return CjwnlAiAssist.firstEmptyIndex( values ) === -1;
        },

        /**
         * @param {object} json the answer of newsletter/ai_assist (Command=subjects)
         * @param {string} label the mark of a proposal
         * @return {{text: string, label: string}[]}
         */
        proposalItems: function ( json, label )
        {
            if ( !json || json.ok !== true || !Array.isArray( json.items ) )
                return [];
            var out = [];
            json.items.forEach( function ( item )
            {
                if ( typeof item === 'string' && item.trim() !== '' )
                    out.push( { text: item, label: label || 'AI — check' } );
            } );
            return out;
        },

        /**
         * @param {object} json the answer of newsletter/ai_assist (Command=review)
         * @return {{kind: string, passage: string, suggestion: string}[]}
         */
        findingItems: function ( json )
        {
            if ( !json || json.ok !== true || !Array.isArray( json.items ) )
                return [];
            var kinds = [ 'spelling', 'grammar', 'tone', 'spam', 'unclear' ];
            var out = [];
            json.items.forEach( function ( item )
            {
                if ( !item || typeof item !== 'object' )
                    return;
                out.push( {
                    kind: kinds.indexOf( item.kind ) === -1 ? 'unclear' : item.kind,
                    passage: typeof item.passage === 'string' ? item.passage : '',
                    suggestion: typeof item.suggestion === 'string' ? item.suggestion : ''
                } );
            } );
            return out;
        },

        /** @return {string} the message of an answer that is not ok */
        errorText: function ( json, fallback )
        {
            return json && typeof json.error === 'string' && json.error !== '' ? json.error : fallback;
        }
    };

    // ------------------------------------------------------------------ the page

    function text( tag, className, content )
    {
        var el = document.createElement( tag );
        if ( className )
            el.className = className;
        if ( content !== undefined )
            el.textContent = content;
        return el;
    }

    function subjectInputs( form )
    {
        return Array.prototype.slice.call( form.querySelectorAll( 'input[name="' + CjwnlAiAssist.SUBJECT_NAME + '"]' ) );
    }

    function post( box, command, language, done )
    {
        var form = box.closest( 'form' );
        var token = form ? form.querySelector( 'input[name="ezxform_token"]' ) : null;
        var body = new URLSearchParams();
        body.append( 'Command', command );
        body.append( 'NodeID', box.getAttribute( 'data-node-id' ) );
        if ( language )
            body.append( 'Language', language );
        if ( token )
            body.append( 'ezxform_token', token.value );
        var headers = { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' };
        if ( token )
            headers[ 'X-CSRF-Token' ] = token.value;
        fetch( box.getAttribute( 'data-url' ), { method: 'POST', headers: headers, body: body.toString(), credentials: 'same-origin' } )
            .then( function ( response ) { return response.json(); } )
            .then( done, function () { done( { ok: false, error: '' } ); } );
    }

    function busy( button, state, status, message )
    {
        button.disabled = state;
        status.textContent = state ? message : '';
    }

    function refreshUseButtons( box, form )
    {
        var disabled = CjwnlAiAssist.useDisabled( subjectInputs( form ).map( function ( input ) { return input.value; } ) );
        box.querySelectorAll( '.cjwnl-ai-use' ).forEach( function ( button )
        {
            button.disabled = disabled;
        } );
        var hint = box.querySelector( '.cjwnl-ai-use-hint' );
        if ( hint )
            hint.hidden = !disabled;
    }

    function drawProposals( box, form, json )
    {
        var list = box.querySelector( '.cjwnl-ai-proposals' );
        var status = box.querySelector( '.cjwnl-ai-proposals-status' );
        list.textContent = '';
        var items = CjwnlAiAssist.proposalItems( json, box.getAttribute( 'data-label-check' ) );
        if ( !items.length )
        {
            status.textContent = CjwnlAiAssist.errorText( json, box.getAttribute( 'data-label-failed' ) );
            return;
        }
        items.forEach( function ( item )
        {
            var li = text( 'li', 'cjwnl-ai-proposal' );
            li.appendChild( text( 'span', box.getAttribute( 'data-class-check' ) || 'a4-badge is-warn', item.label ) );
            li.appendChild( document.createTextNode( ' ' ) );
            li.appendChild( text( 'span', 'cjwnl-ai-proposal-text', item.text ) );
            li.appendChild( document.createTextNode( ' ' ) );
            var use = text( 'button', ( box.getAttribute( 'data-class-button' ) || 'a4-btn a4-btn-small' ) + ' cjwnl-ai-use', box.getAttribute( 'data-label-use' ) );
            use.type = 'button';
            use.addEventListener( 'click', function ()
            {
                var inputs = subjectInputs( form );
                var index = CjwnlAiAssist.firstEmptyIndex( inputs.map( function ( input ) { return input.value; } ) );
                if ( index === -1 )
                    return;
                inputs[index].value = item.text;
                var ab = form.querySelector( 'input[name="' + CjwnlAiAssist.AB_NAME + '"]' );
                if ( ab )
                    ab.checked = true;
                inputs[index].dispatchEvent( new Event( 'input', { bubbles: true } ) );
            } );
            li.appendChild( use );
            list.appendChild( li );
        } );
        refreshUseButtons( box, form );
    }

    function drawFindings( box, json )
    {
        var list = box.querySelector( '.cjwnl-ai-findings' );
        var status = box.querySelector( '.cjwnl-ai-review-status' );
        list.textContent = '';
        if ( !json || json.ok !== true )
        {
            status.textContent = CjwnlAiAssist.errorText( json, box.getAttribute( 'data-label-failed' ) );
            return;
        }
        status.textContent = json.note || '';
        CjwnlAiAssist.findingItems( json ).forEach( function ( item )
        {
            var li = text( 'li', 'cjwnl-ai-finding' );
            li.appendChild( text( 'span', box.getAttribute( 'data-class-kind' ) || 'a4-badge is-info', box.getAttribute( 'data-kind-' + item.kind ) || item.kind ) );
            li.appendChild( document.createTextNode( ' ' ) );
            li.appendChild( text( 'q', '', item.passage ) );
            if ( item.suggestion !== '' )
            {
                li.appendChild( document.createTextNode( ' → ' ) );
                li.appendChild( text( 'span', 'cjwnl-ai-suggestion', item.suggestion ) );
            }
            list.appendChild( li );
        } );
    }

    function wire( box )
    {
        var form = box.closest( 'form' );
        if ( !form )
            return;
        box.querySelectorAll( '[data-cjwnl-ai-control]' ).forEach( function ( el ) { el.hidden = false; } );

        var propose = box.querySelector( '.cjwnl-ai-propose' );
        if ( propose )
            propose.addEventListener( 'click', function ()
            {
                var status = box.querySelector( '.cjwnl-ai-proposals-status' );
                busy( propose, true, status, box.getAttribute( 'data-label-busy' ) );
                post( box, 'subjects', '', function ( json )
                {
                    busy( propose, false, status, '' );
                    drawProposals( box, form, json );
                } );
            } );

        var review = box.querySelector( '.cjwnl-ai-review' );
        if ( review )
            review.addEventListener( 'click', function ()
            {
                var status = box.querySelector( '.cjwnl-ai-review-status' );
                var language = box.querySelector( '.cjwnl-ai-language' );
                busy( review, true, status, box.getAttribute( 'data-label-busy' ) );
                post( box, 'review', language ? language.value : '', function ( json )
                {
                    busy( review, false, status, '' );
                    drawFindings( box, json );
                } );
            } );

        form.addEventListener( 'input', function ( event )
        {
            if ( event.target && event.target.name === CjwnlAiAssist.SUBJECT_NAME )
                refreshUseButtons( box, form );
        } );
    }

    if ( typeof module !== 'undefined' && module.exports )
        module.exports = CjwnlAiAssist;
    else
        root.CjwnlAiAssist = CjwnlAiAssist;

    if ( typeof document !== 'undefined' )
    {
        var start = function ()
        {
            document.querySelectorAll( '.cjwnl-ai-assist' ).forEach( wire );
        };
        if ( document.readyState === 'loading' )
            document.addEventListener( 'DOMContentLoaded', start );
        else
            start();
    }
}( typeof window !== 'undefined' ? window : this ) );
