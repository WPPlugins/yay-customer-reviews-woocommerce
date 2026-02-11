/**
 * YayReviews - YayMail Integration
 *
 * React components for visual preview in YayMail editor.
 * Registers custom elements: Star Rating and Product Cards.
 */

/**
 * Star Rating Element
 * Renders configurable star rating with prompt text
 */
function StarRatingElement(props) {
  const { createElement } = window.wp.element;

  try {
    const { element } = props;
    const data = element.data;
    const { ElementWrapper } = window.yaymailData.shared.core_components;

    // Get configurable attributes with defaults
    const starCount = parseInt(data.star_count, 10) || 5;
    const starSize = parseInt(data.star_size, 10) || 32;
    const starColor = data.star_color || '#f59e0b';
    const starSpacing = parseInt(data.star_spacing, 10) || 4;
    const promptText = data.prompt_text || '';
    const promptColor = data.prompt_color || '#666666';
    const alignment = data.alignment || 'center';

    // Wrapper styles from element data
    const wrapperStyles = {
      backgroundColor: data.background_color || 'transparent',
      paddingTop: (data.padding?.top || 20) + 'px',
      paddingRight: (data.padding?.right || 15) + 'px',
      paddingBottom: (data.padding?.bottom || 20) + 'px',
      paddingLeft: (data.padding?.left || 15) + 'px',
      fontFamily: data.font_family || 'inherit',
    };

    // Generate stars array
    const stars = [];
    for (let i = 0; i < starCount; i++) {
      stars.push(
        createElement('span', {
          key: i,
          style: {
            color: starColor,
            fontSize: starSize + 'px',
            margin: '0 ' + starSpacing + 'px',
            display: 'inline-block',
          },
        }, '★')
      );
    }

    // Prompt text element
    const promptElement = promptText
      ? createElement('p', {
          style: {
            margin: '0 0 10px 0',
            fontSize: '14px',
            color: promptColor,
            textAlign: alignment,
          },
        }, promptText)
      : null;

    return createElement(
      ElementWrapper,
      {
        element,
        className: 'yayrev-star-rating-wrapper',
        style: wrapperStyles,
      },
      createElement(
        'div',
        {
          style: {
            textAlign: alignment,
          },
        },
        promptElement,
        createElement(
          'div',
          {
            style: {
              letterSpacing: starSpacing + 'px',
              display: 'inline-block',
            },
          },
          stars
        )
      )
    );
  } catch (error) {
    console.error('YayReviews StarRatingElement error:', error);
    return createElement('div', {
      style: { padding: '20px', textAlign: 'center', color: '#999' },
    }, 'Error loading Star Rating element');
  }
}

/**
 * Product Cards Element
 * Renders sample product cards with configurable styling
 */
function ProductCardsElement(props) {
  const { createElement } = window.wp.element;

  try {
    const { element } = props;
    const data = element.data;
    const { ElementWrapper } = window.yaymailData.shared.core_components;

    // Get configurable attributes with defaults
    const backgroundColor = data.background_color || 'transparent';
    const cardBackgroundColor = data.card_background_color || '#ffffff';
    const cardBorderColor = data.card_border_color || '#e5e5e5';
    const cardBorderRadius = parseInt(data.card_border_radius, 10) || 8;
    const productNameColor = data.product_name_color || '#333333';
    const linkColor = data.link_color || '#7f54b3';
    const linkText = data.link_text || 'Write a review';
    const imageSize = parseInt(data.image_size, 10) || 60;
    const imageBorderRadius = parseInt(data.image_border_radius, 10) || 4;
    const showProductImage = data.show_product_image !== false;

    // Wrapper styles (section background)
    const wrapperStyles = {
      backgroundColor: backgroundColor,
      paddingTop: (data.padding?.top || 15) + 'px',
      paddingRight: (data.padding?.right || 15) + 'px',
      paddingBottom: (data.padding?.bottom || 15) + 'px',
      paddingLeft: (data.padding?.left || 15) + 'px',
      fontFamily: data.font_family || 'inherit',
    };

    // Sample products data
    const sampleProducts = [
      { name: 'Sample Product' },
      { name: 'Another Product' },
    ];

    // Render single product card
    const renderProductCard = (product, index) => {
      return createElement(
        'div',
        {
          key: index,
          style: {
            margin: '10px 0',
            border: '1px solid ' + cardBorderColor,
            borderRadius: cardBorderRadius + 'px',
            overflow: 'hidden',
            display: 'flex',
            alignItems: 'center',
            backgroundColor: cardBackgroundColor,
          },
        },
        // Product image placeholder (gray box)
        showProductImage && createElement(
          'div',
          {
            style: {
              width: (imageSize + 30) + 'px',
              padding: '15px',
              flexShrink: 0,
            },
          },
          createElement('div', {
            style: {
              width: imageSize + 'px',
              height: imageSize + 'px',
              backgroundColor: '#e0e0e0',
              borderRadius: imageBorderRadius + 'px',
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
              color: '#999',
              fontSize: '10px',
            },
          }, 'Image')
        ),
        // Product info
        createElement(
          'div',
          {
            style: {
              padding: '15px 15px 15px 0',
              flex: 1,
            },
          },
          createElement('p', {
            style: {
              margin: '0 0 8px 0',
              fontWeight: '600',
              color: productNameColor,
              fontSize: '14px',
            },
          }, product.name),
          createElement('a', {
            href: '#',
            onClick: function(e) { e.preventDefault(); },
            style: {
              color: linkColor,
              textDecoration: 'none',
              fontSize: '14px',
            },
          }, linkText + ' →')
        )
      );
    };

    return createElement(
      ElementWrapper,
      {
        element,
        className: 'yayrev-product-cards-wrapper',
        style: wrapperStyles,
      },
      createElement(
        'div',
        { className: 'yayrev-product-cards' },
        sampleProducts.map(renderProductCard)
      )
    );
  } catch (error) {
    console.error('YayReviews ProductCardsElement error:', error);
    return createElement('div', {
      style: { padding: '20px', textAlign: 'center', color: '#999' },
    }, 'Error loading Product Cards element');
  }
}

/**
 * Register elements to YayMail addon store
 */
document.addEventListener('yaymail-loaded', function() {
  if (
    window.yaymailData &&
    window.yaymailData.shared &&
    window.yaymailData.shared.stores &&
    window.yaymailData.shared.stores.useAddonStore
  ) {
    var storeState = window.yaymailData.shared.stores.useAddonStore.getState();
    if (storeState && typeof storeState.registerElement === 'function') {
      storeState.registerElement('yayrev_star_rating', StarRatingElement);
      storeState.registerElement('yayrev_product_cards', ProductCardsElement);
      console.log('YayReviews: Elements registered successfully');
    }
  }
});
