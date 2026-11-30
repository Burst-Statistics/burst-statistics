( function( blocks, element, i18n ) {
  let el = element.createElement;
  let __ = i18n.__;
  let sprintf = i18n.sprintf;
  const blockContent = () => {
      return el(
          'p',
          { className: 'burst-pageviews' },
          sprintf( __( 'This page has been viewed %d times.', 'burst-statistics' ), 0 )
      );
  };

  // Name, title, description, icon and category come from block.json, which
  // WordPress hands to the editor and wordpress.org reads for the plugin
  // page. Only what cannot be expressed as metadata is registered here.
  blocks.registerBlockType( 'burst/pageviews-block', {
    edit: blockContent,
    save: blockContent
  });
}( window.wp.blocks, window.wp.element, window.wp.i18n ) );
