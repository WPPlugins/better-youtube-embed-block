/**
 * External dependencies
 */

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';
import {
  InspectorControls,
  useBlockProps,
  RichText,
  useBlockEditingMode,
  MediaUpload,
  MediaUploadCheck,
} from '@wordpress/block-editor';
import { useState, useRef } from '@wordpress/element';
import {
  PanelBody,
  Spinner,
  TextControl,
  ToggleControl,
  BaseControl,
  Button,
  // eslint-disable-next-line @wordpress/no-unsafe-wp-apis -- HStack has no stable export in the supported WordPress versions; the __experimental alias is the documented import.
  __experimentalHStack as HStack,
  // eslint-disable-next-line @wordpress/no-unsafe-wp-apis -- ToggleGroupControl is still experimental in the supported WordPress versions; the __experimental alias is the documented import.
  __experimentalToggleGroupControl as ToggleGroupControl,
  // eslint-disable-next-line @wordpress/no-unsafe-wp-apis -- ToggleGroupControlOption is still experimental in the supported WordPress versions; the __experimental alias is the documented import.
  __experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';

/**
 * Internal dependencies
 */
import { ReactComponent as BlockIcon } from './assets/block-icon.svg';
import Placeholder from './components/placeholder';
import BlockControls from './components/block-controls';
import Player from './components/player';
import BlockWrapper from './components/block-wrapper';
import {
  getVideoId,
  getStyle,
  getOEmbedUrl,
  resolveOverlay,
  defaultOverlayText,
} from './utils';

import './editor.scss';

/**
 * Rich text formats the caption allows.
 *
 * Mirrors the server-side `wp_kses()` allowlist for the caption, so the editor
 * cannot produce markup the front end silently strips.
 */
const CAPTION_FORMATS = [ 'core/bold', 'core/italic', 'core/link' ];

/**
 * The edit function describes the structure of your block in the context of the
 * editor. This represents what the editor will render when the block is used.
 *
 * @see https://developer.wordpress.org/block-editor/developers/block-api/block-edit-save/#edit
 *
 * @param {Object} props Component props.
 */
export default function Edit( props ) {
  const {
    attributes: {
      url = '',
      caption,
      isMaxResThumbnail,
      thumbnailFormat = 'jpg',
      aspectRatio,
      customThumbnail,
      settings,
    },
    isSelected,
    setAttributes,
    onFocus,
    clientId,
  } = props;

  // A `null` settings attribute (REST import, binding) must not crash the
  // editor: destructuring defaults only apply to `undefined`.
  const settingsObject = settings ?? {};

  const {
    multipleMode,
    videoIds = '',
    playlistId = '',
    loop = 0,
    rel,
    showOverlayText = false,
  } = settingsObject;
  const [ editingURL, setEditingURL ] = useState( url );
  const videoId = getVideoId( url );
  const edittingVideoId = getVideoId( editingURL );
  const [ isEditingURL, setIsEditingURL ] = useState( false );
  const isShowingPlaceholder = ! videoId || isEditingURL;
  const [ isFetchingCaption, setIsFetchingCaption ] = useState( false );
  const customImageButtonRef = useRef();
  const [ thumbnailType, setThumbnailType ] = useState(
    ! customThumbnail ? 'youtube' : 'custom'
  );

  const submitEmbed = ( nextURL ) => {
    if ( ! caption && edittingVideoId && videoId !== edittingVideoId ) {
      // Update caption
      setIsFetchingCaption( true );
      fetchCaption( nextURL );
    }

    setAttributes( { url: nextURL } );
  };

  const fetchCaption = ( newURL ) => {
    if ( newURL ) {
      if ( newURL.length === 11 ) {
        newURL = `https://youtu.be/${ newURL }`;
      }

      fetch( getOEmbedUrl( newURL ) )
        .then( ( res ) => ( res.ok ? res.json() : false ) )
        .then( ( data ) => {
          if ( data && data?.title ) {
            setAttributes( { caption: data.title } );
          }
        } )
        // A network or CORS failure leaves the caption untouched; the editor
        // must not surface an unhandled rejection.
        .catch( () => {} )
        .finally( () => setIsFetchingCaption( false ) );
    }
  };

  const blockProps = useBlockProps( { style: getStyle( { aspectRatio } ) } );

  const blockEditingMode = useBlockEditingMode();

  if ( isShowingPlaceholder ) {
    return (
      <BlockWrapper { ...blockProps }>
        <Placeholder
          icon={ BlockIcon }
          label={ __(
            'YouTube URL or YouTube Video ID',
            'better-youtube-embed-block'
          ) }
          onFocus={ onFocus }
          value={ editingURL }
          isInvalidURL={
            ! edittingVideoId && editingURL && editingURL?.length > 5
          }
          onSubmit={ ( event ) => {
            if ( event ) {
              event.preventDefault();
            }

            setIsEditingURL( false );
            submitEmbed( editingURL );
          } }
          onChange={ ( event ) => {
            setEditingURL( event.target.value );
          } }
        />
      </BlockWrapper>
    );
  }

  const settingsLabel = __( 'Media settings', 'better-youtube-embed-block' );
  const customLabel = __( 'Custom', 'better-youtube-embed-block' );
  const customThumbnailLabel = __(
    'Custom thumbnail',
    'better-youtube-embed-block'
  );

  // Overlay content. Resolved by the same rule the PHP renderer and the save
  // serializer use: the default text applies only when the `overlayText` key
  // is absent, and an explicitly empty value disables the overlay.
  const { hasOverlay, playLabel } = resolveOverlay( settingsObject );
  const overlayText = Object.prototype.hasOwnProperty.call(
    settingsObject,
    'overlayText'
  )
    ? settingsObject.overlayText
    : defaultOverlayText;

  const settingsControl = (
    <>
      <ToggleGroupControl
        isBlock
        label={ __( 'Thumbnail', 'better-youtube-embed-block' ) }
        value={ thumbnailType }
        onChange={ setThumbnailType }
        className="byeb-multiple-mode"
      >
        <ToggleGroupControlOption
          aria-label="YouTube"
          label="YouTube"
          showTooltip
          value="youtube"
          disabled={ !! customThumbnail }
        />
        <ToggleGroupControlOption
          aria-label={ customLabel }
          label={ customLabel }
          showTooltip
          value="custom"
        />
      </ToggleGroupControl>
      { thumbnailType === 'custom' ? (
        <MediaUploadCheck>
          <BaseControl>
            <BaseControl.VisualLabel>
              { customThumbnailLabel }
            </BaseControl.VisualLabel>
            <TextControl
              value={ customThumbnail ?? '' }
              onChange={ ( value ) =>
                setAttributes( { customThumbnail: value } )
              }
              placeholder="https://example.com/bg.jpg"
              autoComplete="off"
              className="custom-video-thumbnail"
              __next40pxDefaultSize
              __nextHasNoMarginBottom
            />
            <MediaUpload
              title={ customThumbnailLabel }
              onSelect={ ( image ) =>
                setAttributes( { customThumbnail: image.url } )
              }
              allowedTypes={ [ 'image' ] }
              render={ ( { open } ) => (
                <HStack spacing={ 2 } justify="flex-start">
                  <Button
                    onClick={ open }
                    ref={ customImageButtonRef }
                    variant="secondary"
                    size="small"
                  >
                    { ! customThumbnail
                      ? __( 'Select image', 'better-youtube-embed-block' )
                      : __( 'Replace image', 'better-youtube-embed-block' ) }
                  </Button>
                  { !! customThumbnail && (
                    <Button
                      onClick={ () => {
                        setAttributes( { customThumbnail: undefined } );
                        customImageButtonRef.current.focus();
                      } }
                      variant="secondary"
                      size="small"
                    >
                      { __( 'Remove image', 'better-youtube-embed-block' ) }
                    </Button>
                  ) }
                </HStack>
              ) }
            />
          </BaseControl>
        </MediaUploadCheck>
      ) : (
        <>
          <ToggleControl
            label={ __(
              'Load the high-resolution image',
              'better-youtube-embed-block'
            ) }
            checked={ isMaxResThumbnail ?? false }
            onChange={ ( value ) =>
              setAttributes( { isMaxResThumbnail: value } )
            }
            help={ __(
              'Enable this setting only if the video has a high-resolution image.',
              'better-youtube-embed-block'
            ) }
            disabled={ !! customThumbnail }
            __next40pxDefaultSize
            __nextHasNoMarginBottom
          />

          <ToggleGroupControl
            isBlock
            label={ __( 'Format', 'better-youtube-embed-block' ) }
            value={
              [ 'jpg', 'webp' ].includes( thumbnailFormat )
                ? thumbnailFormat
                : 'jpg'
            }
            onChange={ ( value ) =>
              setAttributes( { thumbnailFormat: value } )
            }
            className="byeb-multiple-mode"
          >
            <ToggleGroupControlOption
              aria-label="JPG"
              label="JPG"
              showTooltip
              value="jpg"
              disabled={ !! customThumbnail }
            />
            <ToggleGroupControlOption
              aria-label="WebP"
              label="WebP"
              showTooltip
              value="webp"
              disabled={ !! customThumbnail }
            />
          </ToggleGroupControl>
        </>
      ) }

      <TextControl
        label={ __( 'Aspect ratio', 'better-youtube-embed-block' ) }
        list={ `${ clientId }-aspect-ratio` }
        value={ aspectRatio }
        onChange={ ( value ) => setAttributes( { aspectRatio: value } ) }
        placeholder="16/9"
        autoComplete="off"
        help={ __(
          "Set a custom aspect ratio for the video. Some common values are '16/9' for HD videos, '9/16' for short videos. The default value is '16/9'.",
          'better-youtube-embed-block'
        ) }
        __next40pxDefaultSize
        __nextHasNoMarginBottom
      />
      <datalist id={ `${ clientId }-aspect-ratio` }>
        <option value="9/16" />
        <option value="1" />
        <option value="4/3" />
        <option value="2" />
        <option value="21/9" />
      </datalist>

      <ToggleGroupControl
        isBlock
        isDeselectable
        label={ __( 'Multiple mode', 'better-youtube-embed-block' ) }
        value={ multipleMode }
        onChange={ ( value ) =>
          setAttributes( { settings: { ...settings, multipleMode: value } } )
        }
        className="byeb-multiple-mode"
      >
        <ToggleGroupControlOption
          aria-label={ __( 'Multiple videos', 'better-youtube-embed-block' ) }
          label={ __( 'Multiple', 'better-youtube-embed-block' ) }
          showTooltip
          value="multiple"
        />
        <ToggleGroupControlOption
          aria-label={ __(
            'The whole playlist',
            'better-youtube-embed-block'
          ) }
          label={ __( 'Playlist', 'better-youtube-embed-block' ) }
          showTooltip
          value="playlist"
        />
      </ToggleGroupControl>

      { multipleMode === 'multiple' && (
        <TextControl
          label={ __( 'Input video IDs', 'better-youtube-embed-block' ) }
          value={ videoIds }
          onChange={ ( value ) =>
            setAttributes( { settings: { ...settings, videoIds: value } } )
          }
          help={ __(
            'Input a comma-separated list of video IDs',
            'better-youtube-embed-block'
          ) }
          autoComplete="off"
          __next40pxDefaultSize
          __nextHasNoMarginBottom
        />
      ) }

      { multipleMode === 'playlist' && (
        <TextControl
          label={ __( 'Input a playlist ID', 'better-youtube-embed-block' ) }
          value={ playlistId }
          onChange={ ( value ) =>
            setAttributes( { settings: { ...settings, playlistId: value } } )
          }
          help={ __(
            'Make sure the initial video is from this playlist.',
            'better-youtube-embed-block'
          ) }
          autoComplete="off"
          __next40pxDefaultSize
          __nextHasNoMarginBottom
        />
      ) }

      <ToggleControl
        label={ __( 'Loop continuously', 'better-youtube-embed-block' ) }
        checked={ loop === 1 }
        onChange={ ( value ) =>
          setAttributes( { settings: { ...settings, loop: value ? 1 : 0 } } )
        }
        help={ __(
          'Play all other videos or the entire playlist, if any, and then start again. If there is only one video, it will play repeatedly.',
          'better-youtube-embed-block'
        ) }
        __next40pxDefaultSize
        __nextHasNoMarginBottom
      />

      <ToggleControl
        label={ __(
          'Show related videos from the same channel',
          'better-youtube-embed-block'
        ) }
        checked={ rel === 0 }
        onChange={ ( value ) =>
          setAttributes( { settings: { ...settings, rel: value ? 0 : 1 } } )
        }
        __next40pxDefaultSize
        __nextHasNoMarginBottom
      />

      <ToggleControl
        label={ __( 'Show overlay text', 'better-youtube-embed-block' ) }
        checked={ showOverlayText }
        onChange={ ( value ) =>
          setAttributes( {
            settings: { ...settings, showOverlayText: value },
          } )
        }
        help={ __(
          'Display a custom message over the video thumbnail, such as a cookie consent notice.',
          'better-youtube-embed-block'
        ) }
        __next40pxDefaultSize
        __nextHasNoMarginBottom
      />

      { showOverlayText && (
        <TextControl
          label={ __( 'Overlay text', 'better-youtube-embed-block' ) }
          value={ typeof overlayText === 'string' ? overlayText : '' }
          placeholder={ defaultOverlayText }
          onChange={ ( value ) =>
            setAttributes( { settings: { ...settings, overlayText: value } } )
          }
          autoComplete="off"
          __next40pxDefaultSize
          __nextHasNoMarginBottom
        />
      ) }
    </>
  );

  return (
    <>
      { isSelected && (
        <>
          <BlockControls
            showEditButton={ videoId }
            switchBackToURLInput={ () => setIsEditingURL( true ) }
            showFetchCaption={ !! getVideoId( url ) }
            url={ url }
            fetchCaption={ fetchCaption }
            showSettings={ blockEditingMode === 'contentOnly' }
            settingsLabel={ settingsLabel }
            settingsControl={ settingsControl }
          />
          { videoId && (
            <InspectorControls group="settings">
              <PanelBody title={ settingsLabel } initialOpen={ true }>
                { settingsControl }
              </PanelBody>
            </InspectorControls>
          ) }
        </>
      ) }
      <BlockWrapper { ...blockProps }>
        { ! isShowingPlaceholder && videoId && (
          <>
            <Player
              id={ videoId }
              playLabel={ playLabel }
              hasOverlay={ hasOverlay }
              isMaxResThumbnail={ isMaxResThumbnail }
              thumbnailFormat={ thumbnailFormat }
              backgroundImage={ customThumbnail }
            />
            { isFetchingCaption ? (
              <Spinner />
            ) : (
              <RichText
                tagName="figcaption"
                className="yb-caption"
                placeholder={ __(
                  'Add caption',
                  'better-youtube-embed-block'
                ) }
                value={ caption }
                onChange={ ( value ) => setAttributes( { caption: value } ) }
                allowedFormats={ CAPTION_FORMATS }
                inlineToolbar
              />
            ) }
          </>
        ) }
      </BlockWrapper>
    </>
  );
}
