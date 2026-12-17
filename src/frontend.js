/**
 * Handle YouTube video
 * Adapted from https://github.com/paulirish/lite-youtube-embed
 */

/**
 * Builds the iframe query parameters for a player.
 *
 * `data-params` is block-authored JSON; malformed content must not break
 * click-to-play, so it falls back to empty params.
 *
 * Autoplay is only appended on paths with a user gesture or without
 * interaction requirements: the click path always (the gesture permits it,
 * including the force-iframe flow it exists for), the intersection path only
 * when the player is not force-iframe. The YouTube IFrame API path starts
 * playback programmatically and never needs it.
 *
 * @param {string} dataParams The `data-params` JSON attribute value.
 * @param {Object} flags      Handler flags: `needsYTApi`, `forceIframe`, `fromClick`.
 * @return {URLSearchParams} The iframe query parameters.
 */
export const getParams = ( dataParams, flags ) => {
  const { needsYTApi, forceIframe, fromClick } = flags;

  let parsed = {};
  try {
    parsed = dataParams ? JSON.parse( dataParams ) : {};
  } catch {
    parsed = {};
  }

  const params = new URLSearchParams( parsed );
  if ( ! needsYTApi && ( fromClick || ! forceIframe ) ) {
    params.append( 'autoplay', '1' );
  }
  params.append( 'playsinline', '1' );

  return params;
};

class YoutubeVideoHandler {
  constructor( element ) {
    // Bail if there is no valid element
    if ( ! element || ! element?.dataset?.videoId ) {
      return;
    }

    this.element = element;
    this.videoId = this.element.dataset.videoId;
    const parentClass = this.element.parentNode.classList;

    this.needsYTApi =
      /Mobi/i.test( window.navigator.userAgent ) ||
      /Apple/i.test( navigator.vendor );
    this.forceIframe =
      parentClass.contains( 'force-iframe' ) ||
      ( parentClass.contains( 'ifr-unsupported' ) &&
        /iPhone/.test( window.navigator.userAgent ) );

    // Kick start
    this.init();
  }

  /**
   * Kick start
   */
  init() {
    /**
     * Force lazy rendering iframe
     */
    if ( this.forceIframe ) {
      const observer = new IntersectionObserver(
        ( entries ) => {
          entries.forEach( ( entry ) => {
            if ( entry.isIntersecting ) {
              if ( ! entry.target.classList.contains( 'is-activated' ) ) {
                // Create the iframe
                this.createIframe( this.buildParams( entry.target, false ) );

                // Mark the video is activated
                entry.target.classList.add( 'is-activated' );

                // Stop observing the element since the video is now loaded
                observer.unobserve( entry.target );
              }
            }
          } );
        },
        {
          rootMargin: '0px',
        }
      );

      observer.observe( this.element );
    }

    /**
     * Click the block
     */
    this.element.addEventListener(
      'click',
      () => {
        if ( this.element.classList.contains( 'is-activated' ) ) {
          return;
        }

        this.element.classList.add( 'is-activated' );

        // Get params
        const params = this.buildParams( this.element, true );
        if ( this.needsYTApi ) {
          this.playVideo( Object.fromEntries( params.entries() ) );
        } else {
          const iframeElement = this.createIframe( params );
          iframeElement.focus();
        }
      },
      { once: true }
    );
  }

  buildParams( element, fromClick ) {
    return getParams( element?.dataset?.params, {
      needsYTApi: this.needsYTApi,
      forceIframe: this.forceIframe,
      fromClick,
    } );
  }

  async playVideo( playerVars ) {
    this.loadYTAPI();

    await this.ytApiPromise;

    const videoPlaceholder = document.createElement( 'div' );
    this.element.append( videoPlaceholder );
    const videoId = this.videoId;

    new YT.Player( videoPlaceholder, {
      width: '100%',
      videoId,
      playerVars,
      events: {
        onReady: ( event ) => event.target.playVideo(),
      },
    } );
  }

  loadYTAPI() {
    if ( window?.YT?.Player ) {
      return;
    }

    this.ytApiPromise = new Promise( ( res, rej ) => {
      const el = document.createElement( 'script' );
      el.src = 'https://www.youtube.com/iframe_api';
      el.async = true;
      el.onload = () => {
        YT.ready( res );
      };
      el.onerror = rej;
      this.element.append( el );
    } );
  }

  createIframe( params ) {
    const iframeElement = document.createElement( 'iframe' );
    iframeElement.width = 560;
    iframeElement.height = 315;
    iframeElement.title = this.element?.dataset?.title ?? 'Play';
    iframeElement.allow =
      'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture';
    iframeElement.allowFullscreen = true;
    iframeElement.src = `https://www.youtube-nocookie.com/embed/${ encodeURIComponent(
      this.videoId
    ) }?${ params.toString() }`;

    this.element.append( iframeElement );

    return iframeElement;
  }
}

/**
 * Initialize the YouTube videos
 *
 * @param {Node} container
 */
export const initVideos = ( container ) => {
  const ytPlayers = container.querySelectorAll(
    '.wp-block-boldblocks-youtube-block .yb-player'
  );

  ytPlayers.forEach( ( element ) => new YoutubeVideoHandler( element ) );
};

/**
 * Make sure the logic run event the script is defered or delayed.
 *
 * @param {() => void} fn
 */
const domReady = ( fn ) =>
  document.readyState !== 'loading'
    ? fn()
    : document.addEventListener( 'DOMContentLoaded', fn );

const observer = new MutationObserver( ( mutationsList ) => {
  for ( const mutation of mutationsList ) {
    if ( ! mutation.addedNodes.length ) {
      continue;
    }

    initVideos( mutation.target || document );

    // Query loops rendered after the first load must be observed too.
    for ( const node of mutation.addedNodes ) {
      if (
        1 === node.nodeType &&
        node.matches( '.wp-block-query[data-wp-interactive]' )
      ) {
        observer.observe( node, {
          childList: true,
          subtree: true,
        } );
      }
    }
  }
} );

/**
 * Kick start the script on frontend.
 */
domReady( () => {
  // First load
  initVideos( document );

  // On potential async reuqests
  document
    .querySelectorAll( '.wp-block-query[data-wp-interactive]' )
    .forEach( ( queryLoop ) => {
      observer.observe( queryLoop, {
        childList: true,
        subtree: true,
      } );
    } );
} );
