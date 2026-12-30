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
    const starColor = data.star_color || "#f59e0b";
    const starSpacing = parseInt(data.star_spacing, 10) || 4;
    const promptText = data.prompt_text || "";
    const promptColor = data.prompt_color || "#666666";
    const alignment = data.alignment || "center";

    // Wrapper styles from element data
    const wrapperStyles = {
      backgroundColor: data.background_color || "transparent",
      paddingTop: (data.padding?.top || 20) + "px",
      paddingRight: (data.padding?.right || 15) + "px",
      paddingBottom: (data.padding?.bottom || 20) + "px",
      paddingLeft: (data.padding?.left || 15) + "px",
      fontFamily: data.font_family || "inherit",
    };

    // Generate stars array
    const stars = [];
    for (let i = 0; i < starCount; i++) {
      stars.push(
        createElement(
          "span",
          {
            key: i,
            style: {
              color: starColor,
              fontSize: starSize + "px",
              margin: "0 " + starSpacing + "px",
              display: "inline-block",
            },
          },
          "★",
        ),
      );
    }

    // Prompt text element
    const promptElement = promptText
      ? createElement(
          "p",
          {
            style: {
              margin: "0 0 10px 0",
              fontSize: "14px",
              color: promptColor,
              textAlign: alignment,
            },
          },
          promptText,
        )
      : null;

    return createElement(
      ElementWrapper,
      {
        element,
        className: "yayrev-star-rating-wrapper",
        style: wrapperStyles,
      },
      createElement(
        "div",
        {
          style: {
            textAlign: alignment,
          },
        },
        promptElement,
        createElement(
          "div",
          {
            style: {
              letterSpacing: starSpacing + "px",
              display: "inline-block",
            },
          },
          stars,
        ),
      ),
    );
  } catch (error) {
    console.error("YayReviews StarRatingElement error:", error);
    return createElement(
      "div",
      {
        style: { padding: "20px", textAlign: "center", color: "#999" },
      },
      "Error loading Star Rating element",
    );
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
    const backgroundColor = data.background_color || "transparent";
    const cardBackgroundColor = data.card_background_color || "#ffffff";
    const cardBorderColor = data.card_border_color || "#e5e5e5";
    const cardBorderRadius = parseInt(data.card_border_radius, 10) || 8;
    const productNameColor = data.product_name_color || "#333333";
    const linkColor = data.link_color || "#7f54b3";
    const linkText = data.link_text || "Write a review";
    const imageSize = parseInt(data.image_size, 10) || 60;
    const imageBorderRadius = parseInt(data.image_border_radius, 10) || 4;
    const showProductImage = data.show_product_image !== false;
    const showRatingStars = data.show_rating_stars !== false;

    // Wrapper styles (section background)
    const wrapperStyles = {
      backgroundColor: backgroundColor,
      paddingTop: (data.padding?.top || 15) + "px",
      paddingRight: (data.padding?.right || 15) + "px",
      paddingBottom: (data.padding?.bottom || 15) + "px",
      paddingLeft: (data.padding?.left || 15) + "px",
      fontFamily: data.font_family || "inherit",
    };

    // Sample products data
    const sampleProducts = [
      { name: "Sample Product" },
      { name: "Another Product" },
    ];

    // Render single product card
    const renderProductCard = (product, index) => {
      return createElement(
        "div",
        {
          key: index,
          style: {
            margin: "10px 0",
            border: "1px solid " + cardBorderColor,
            borderRadius: cardBorderRadius + "px",
            overflow: "hidden",
            display: "flex",
            alignItems: "center",
            backgroundColor: cardBackgroundColor,
          },
        },
        // Product image placeholder (gray box)
        showProductImage &&
          createElement(
            "div",
            {
              style: {
                width: imageSize + 30 + "px",
                padding: "15px",
                flexShrink: 0,
              },
            },
            createElement(
              "div",
              {
                style: {
                  width: imageSize + "px",
                  height: imageSize + "px",
                  backgroundColor: "#e0e0e0",
                  borderRadius: imageBorderRadius + "px",
                  display: "flex",
                  alignItems: "center",
                  justifyContent: "center",
                  color: "#999",
                  fontSize: "10px",
                },
              },
              "Image",
            ),
          ),
        // Product info
        createElement(
          "div",
          {
            style: {
              padding: "15px 15px 15px 0",
              flex: 1,
            },
          },
          createElement(
            "p",
            {
              style: {
                margin: "0 0 8px 0",
                fontWeight: "600",
                color: productNameColor,
                fontSize: "14px",
              },
            },
            product.name,
          ),
          showRatingStars &&
            createElement(
              "div",
              {
                style: {
                  margin: "0 0 8px 0",
                  color: "#f59e0b",
                  fontSize: "24px",
                  lineHeight: 1,
                },
              },
              "★★★★★",
            ),
          createElement(
            "a",
            {
              href: "#",
              onClick: function (e) {
                e.preventDefault();
              },
              style: {
                color: linkColor,
                textDecoration: "none",
                fontSize: "14px",
              },
            },
            linkText + " →",
          ),
        ),
      );
    };

    return createElement(
      ElementWrapper,
      {
        element,
        className: "yayrev-product-cards-wrapper",
        style: wrapperStyles,
      },
      createElement(
        "div",
        { className: "yayrev-product-cards" },
        sampleProducts.map(renderProductCard),
      ),
    );
  } catch (error) {
    console.error("YayReviews ProductCardsElement error:", error);
    return createElement(
      "div",
      {
        style: { padding: "20px", textAlign: "center", color: "#999" },
      },
      "Error loading Product Cards element",
    );
  }
}

/**
 * Product Recommendations Element
 * Renders high-rated product cards with configurable top content, price, and buy button.
 * Attribute keys match ProductRecommendationsElement::get_data().
 */
function ProductRecommendationsElement(props) {
  const { createElement } = window.wp.element;

  try {
    const { element } = props;
    const data = element.data;
    const { ElementWrapper } = window.yaymailData.shared.core_components;

    // Visibility
    const showingItems = Array.isArray(data.showing_items)
      ? data.showing_items
      : [
          "top_content",
          "product_image",
          "product_name",
          "product_price",
          "buy_button",
        ];
    const showTopContent = showingItems.includes("top_content");
    const showImage = showingItems.includes("product_image");
    const showName = showingItems.includes("product_name");
    const showPrice = showingItems.includes("product_price");
    const showButton = showingItems.includes("buy_button");

    // Styles
    const backgroundColor = data.background_color || "#ffffff";
    const textColor = data.text_color || "#333333";
    const fontFamily = data.font_family || "inherit";
    const topContent =
      data.top_content ||
      '<p style="text-align:center"><span style="font-size:18px"><strong>YOU MIGHT ALSO LIKE</strong></span></p><p style="text-align:center;font-size:14px;color:#666666;">Highly-rated products our customers love</p>';
    const priceColor = data.price_color || "#333333";
    const cardBackgroundColor = data.card_background_color || "#f9f9f9";
    const cardBorderColor = data.card_border_color || "#e5e5e5";
    const cardBorderRadius = parseInt(data.card_border_radius, 10) || 8;
    const imageSize = parseInt(data.image_size, 10) || 80;
    const imageBorderRadius = parseInt(data.image_border_radius, 10) || 4;
    const buyButtonLabel = data.buy_button_label || "BUY NOW";
    const buyButtonBgColor = data.buy_button_background_color || "#96588a";
    const buyButtonTextColor = data.buy_button_text_color || "#ffffff";
    const numberOfProducts = Math.max(
      1,
      parseInt(data.number_of_products, 10) || 3,
    );

    const wrapperStyles = {
      backgroundColor,
      fontFamily,
      color: textColor,
      paddingTop: (data.padding?.top || 15) + "px",
      paddingRight: (data.padding?.right || 50) + "px",
      paddingBottom: (data.padding?.bottom || 15) + "px",
      paddingLeft: (data.padding?.left || 50) + "px",
    };

    // Mirror numberOfProducts setting so preview matches email output
    const sampleData = [
      { name: "Sample Product", price: "$29.99" },
      { name: "Another Product", price: "$49.99" },
      { name: "Popular Product", price: "$19.99" },
      { name: "Featured Item", price: "$39.99" },
      { name: "Top Pick", price: "$24.99" },
    ].slice(0, numberOfProducts);

    const renderCard = (product, index) =>
      createElement(
        "div",
        {
          key: index,
          style: {
            margin: "10px 0",
            display: "flex",
            alignItems: "center",
            border: "1px solid " + cardBorderColor,
            borderRadius: cardBorderRadius + "px",
            overflow: "hidden",
            backgroundColor: cardBackgroundColor,
          },
        },
        // Image placeholder — use WC placeholder image URL localized from PHP
        showImage &&
          createElement(
            "div",
            {
              style: {
                width: imageSize + 30 + "px",
                padding: "15px",
                flexShrink: 0,
              },
            },
            createElement("img", {
              src:
                (window.yayrevYaymailData &&
                  window.yayrevYaymailData.placeholderImage) ||
                "",
              alt: "",
              style: {
                width: imageSize + "px",
                height: imageSize + "px",
                borderRadius: imageBorderRadius + "px",
                objectFit: "cover",
                display: "block",
              },
            }),
          ),
        // Product info
        createElement(
          "div",
          { style: { padding: "15px", flex: 1 } },
          showName &&
            createElement(
              "p",
              {
                style: {
                  margin: "0 0 4px",
                  fontWeight: "600",
                  color: textColor,
                  fontSize: "14px",
                },
              },
              product.name,
            ),
          showPrice &&
            createElement(
              "p",
              {
                style: {
                  margin: "0 0 10px",
                  color: priceColor,
                  fontSize: "14px",
                },
              },
              product.price,
            ),
          showButton &&
            createElement(
              "span",
              {
                style: {
                  display: "inline-block",
                  padding: "6px 14px",
                  backgroundColor: buyButtonBgColor,
                  color: buyButtonTextColor,
                  borderRadius: "4px",
                  fontSize: "13px",
                  fontWeight: "700",
                },
              },
              buyButtonLabel,
            ),
        ),
      );

    return createElement(
      ElementWrapper,
      {
        element,
        className: "yayrev-product-recommendations-wrapper",
        style: wrapperStyles,
      },
      // Top content rendered as raw HTML
      showTopContent &&
        createElement("div", {
          style: { marginBottom: "12px" },
          dangerouslySetInnerHTML: { __html: topContent },
        }),
      // Product cards
      createElement(
        "div",
        { className: "yayrev-recommendations-cards" },
        sampleData.map(renderCard),
      ),
    );
  } catch (error) {
    console.error("YayReviews ProductRecommendationsElement error:", error);
    return createElement(
      "div",
      {
        style: { padding: "20px", textAlign: "center", color: "#999" },
      },
      "Error loading Product Recommendations element",
    );
  }
}

/**
 * Register elements to YayMail addon store
 */
document.addEventListener("yaymail-loaded", function () {
  if (
    window.yaymailData &&
    window.yaymailData.shared &&
    window.yaymailData.shared.stores &&
    window.yaymailData.shared.stores.useAddonStore
  ) {
    var storeState = window.yaymailData.shared.stores.useAddonStore.getState();
    if (storeState && typeof storeState.registerElement === "function") {
      storeState.registerElement("yayrev_star_rating", StarRatingElement);
      storeState.registerElement("yayrev_product_cards", ProductCardsElement);
      storeState.registerElement(
        "yayrev_product_recommendations",
        ProductRecommendationsElement,
      );
    }
  }
});
