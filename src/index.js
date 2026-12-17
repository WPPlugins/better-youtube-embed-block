/**
 * Registers a new block provided a unique name and an object defining its behavior.
 *
 * @see https://developer.wordpress.org/block-editor/reference-guides/block-api/block-registration/
 */
import { registerBlockType } from '@wordpress/blocks';

/**
 * Lets webpack process CSS, SASS or SCSS files referenced in JavaScript files.
 * All files containing `style` keyword are bundled together. The code used
 * gets applied both to the front of your site and to the editor.
 *
 * @see https://www.npmjs.com/package/@wordpress/scripts#using-css
 */
import './style.scss';

/**
 * Internal dependencies
 */
import { ReactComponent as BlockIcon } from './assets/block-icon.svg';
import metadata from './block.json';
import edit from './edit';
import save from './save';
import transforms from './transforms';

/**
 * Every block starts by registering a new block type definition.
 *
 * @see https://developer.wordpress.org/block-editor/reference-guides/block-api/block-registration/
 */
registerBlockType( metadata, {
  icon: BlockIcon,
  transforms,
  edit,
  save,
  // Markup saved before the aspect-ratio normalization ("75.00%" → "75%").
  // Keeping the old serializer as a deprecated version lets existing posts
  // validate instead of showing a block recovery prompt.
  deprecated: [
    {
      save: ( props ) => save( props, { legacyAspectRatio: true } ),
    },
  ],
} );
