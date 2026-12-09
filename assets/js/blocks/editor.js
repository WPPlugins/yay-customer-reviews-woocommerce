(function () {
  "use strict";

  var registerBlockType = wp.blocks.registerBlockType;
  var el = wp.element.createElement;
  var Fragment = wp.element.Fragment;
  var __ = wp.i18n.__;
  var InspectorControls = wp.blockEditor.InspectorControls;
  var PanelBody = wp.components.PanelBody;
  var TextControl = wp.components.TextControl;
  var ToggleControl = wp.components.ToggleControl;
  var SelectControl = wp.components.SelectControl;
  var CheckboxControl = wp.components.CheckboxControl;
  var BaseControl = wp.components.BaseControl;
  var Placeholder = wp.components.Placeholder;
  // NumberControl: stable in WP 5.9+, experimental before
  var NumberControl =
    wp.components.NumberControl || wp.components.__experimentalNumberControl;

  /** Convert a flat value list to SelectControl options, capitalizing plain-string labels */
  function opts(values) {
    return values.map(function (v) {
      if (typeof v === "object") return v;
      return { label: v.charAt(0).toUpperCase() + v.slice(1), value: v };
    });
  }

  /** Render a single control field from a config descriptor */
  function renderCtrl(cfg, attributes, setAttributes) {
    var onChange = function (val) {
      var patch = {};
      patch[cfg.key] = cfg.type === "number" ? parseInt(val, 10) || 0 : val;
      setAttributes(patch);
    };
    // Optional: another toggle's attribute key that, when true, disables this field
    // (e.g. product pickers disabled while "Limit to the product being viewed" is on).
    var disabled = cfg.disabledWhen ? !!attributes[cfg.disabledWhen] : false;

    if (cfg.type === "toggle") {
      return el(ToggleControl, {
        key: cfg.key,
        label: cfg.label,
        checked: !!attributes[cfg.key],
        disabled: disabled,
        onChange: function (val) {
          var patch = {};
          patch[cfg.key] = val;
          setAttributes(patch);
        },
      });
    }
    if (cfg.type === "select") {
      return el(SelectControl, {
        key: cfg.key,
        label: cfg.label,
        value: attributes[cfg.key],
        options: cfg.options,
        disabled: disabled,
        onChange: onChange,
      });
    }
    if (cfg.type === "multi-select") {
      // Stored as a comma-separated string (e.g. "product,store"), same convention
      // as the admin-settings shortcode builder's multi-select combobox.
      var selected = (attributes[cfg.key] || "").split(",").filter(Boolean);
      return el(
        BaseControl,
        { key: cfg.key, label: cfg.label },
        cfg.options.map(function (o) {
          return el(CheckboxControl, {
            key: o.value,
            label: o.label,
            checked: selected.indexOf(o.value) !== -1,
            onChange: function (checked) {
              var next = checked
                ? selected.concat([o.value])
                : selected.filter(function (v) {
                    return v !== o.value;
                  });
              var patch = {};
              patch[cfg.key] = next.join(",");
              setAttributes(patch);
            },
          });
        }),
      );
    }
    if (cfg.type === "related-signals") {
      // related_signals CSV as "find from" sources plus a "similar ratings" filter,
      // in RelatedReviewsService::SIGNALS order. No source = "" (global setting):
      // rating alone would find nothing, so its toggle waits for a source.
      var picked = (attributes[cfg.key] || "").split(",").filter(Boolean);
      var sources = RELATED_SOURCES.filter(function (s) {
        return picked.indexOf(s.value) !== -1;
      }).map(function (s) {
        return s.value;
      });
      var rating = picked.indexOf("rating") !== -1;
      var emit = function (nextSources, nextRating) {
        var patch = {};
        patch[cfg.key] = nextSources.length
          ? ["product", "topics", "rating", "category"]
              .filter(function (v) {
                return v === "rating" ? nextRating : nextSources.indexOf(v) !== -1;
              })
              .join(",")
          : "";
        setAttributes(patch);
      };
      return el(
        BaseControl,
        { key: cfg.key, label: cfg.label },
        RELATED_SOURCES.map(function (s) {
          return el(CheckboxControl, {
            key: s.value,
            label: s.label,
            checked: sources.indexOf(s.value) !== -1,
            onChange: function (checked) {
              emit(
                checked
                  ? sources.concat([s.value])
                  : sources.filter(function (v) {
                      return v !== s.value;
                    }),
                rating,
              );
            },
          });
        }),
        el(ToggleControl, {
          label: __("Only similar ratings", "yay-customer-reviews-woocommerce"),
          help: sources.length
            ? __(
                "Keeps only reviews within one star of this one; can leave none.",
                "yay-customer-reviews-woocommerce",
              )
            : __(
                "Pick a source first; otherwise the global setting applies.",
                "yay-customer-reviews-woocommerce",
              ),
          checked: rating,
          disabled: !sources.length,
          onChange: function (val) {
            emit(sources, val);
          },
        }),
      );
    }
    if (cfg.type === "number") {
      // Fall back to TextControl when NumberControl is unavailable
      var NumEl = NumberControl || TextControl;
      return el(NumEl, {
        key: cfg.key,
        label: cfg.label,
        value: attributes[cfg.key],
        min: cfg.min !== undefined ? cfg.min : 0,
        max: cfg.max,
        disabled: disabled,
        onChange: onChange,
      });
    }
    return el(TextControl, {
      key: cfg.key,
      label: cfg.label,
      value: attributes[cfg.key] || "",
      disabled: disabled,
      onChange: onChange,
    });
  }

  /** Build the full edit() output: InspectorControls sidebar + Placeholder canvas */
  function makeEdit(title, icon, description, controls) {
    return function (props) {
      return el(
        Fragment,
        null,
        el(
          InspectorControls,
          null,
          el(
            PanelBody,
            {
              title: __("Settings", "yay-customer-reviews-woocommerce"),
              initialOpen: true,
            },
            controls.map(function (cfg) {
              return renderCtrl(cfg, props.attributes, props.setAttributes);
            }),
          ),
        ),
        el(Placeholder, {
          icon: icon,
          label: title,
          instructions: description,
        }),
      );
    };
  }

  /** Register a YayReviews block */
  function register(name, title, icon, description, attributes, controls) {
    registerBlockType(name, {
      title: title,
      icon: icon,
      category: "yayreviews",
      description: description,
      attributes: attributes,
      edit: makeEdit(title, icon, description, controls),
      save: function () {
        return null;
      },
    });
  }

  // "View related reviews" button on each card (All Reviews, Testimonials).
  // Mirrored in src/Premium/Blocks/BlockAttributes.php. Count/signals stay ""
  // when empty so the block omits them and the global settings apply - count is
  // a text field because the number control would turn "" into 0.
  var RELATED_ATTRS = {
    show_related: { type: "boolean", default: false },
    related_count: { type: "string", default: "" },
    related_signals: { type: "string", default: "" },
  };
  // Signals that find candidates; "rating" only filters what these find.
  var RELATED_SOURCES = [
    { value: "product", label: __("Same product", "yay-customer-reviews-woocommerce") },
    { value: "topics", label: __("Shared topics", "yay-customer-reviews-woocommerce") },
    { value: "category", label: __("Related products", "yay-customer-reviews-woocommerce") },
  ];
  var RELATED_CONTROLS = [
    {
      type: "toggle",
      key: "show_related",
      label: __("Show \"View related reviews\" button", "yay-customer-reviews-woocommerce"),
    },
    {
      type: "text",
      key: "related_count",
      label: __(
        "Related reviews to show (1-12, empty = global setting)",
        "yay-customer-reviews-woocommerce",
      ),
    },
    {
      type: "related-signals",
      key: "related_signals",
      label: __(
        "Find related reviews from (none = global setting)",
        "yay-customer-reviews-woocommerce",
      ),
    },
  ];

  // ── Core blocks ────────────────────────────────────────────────────────────

  register(
    "yayreviews/all-reviews",
    __("All Reviews", "yay-customer-reviews-woocommerce"),
    "list-view",
    __(
      "Display all reviews from your products.",
      "yay-customer-reviews-woocommerce",
    ),
    Object.assign({
      per_page: { type: "integer", default: 10 },
      min_rating: { type: "integer", default: 0 },
      layout: { type: "string", default: "list" },
      sort_default: { type: "string", default: "date" },
      show_filters: { type: "boolean", default: true },
      show_search: { type: "boolean", default: true },
      filter_rating: { type: "boolean", default: true },
      filter_verified: { type: "boolean", default: true },
      filter_media: { type: "boolean", default: true },
      filter_product: { type: "boolean", default: true },
      show_product: { type: "boolean", default: true },
      show_author: { type: "boolean", default: true },
      show_date: { type: "boolean", default: true },
      show_verified: { type: "boolean", default: true },
      show_badges: { type: "boolean", default: true },
      show_media: { type: "boolean", default: true },
      show_media_wall: { type: "boolean", default: false },
      show_topics: { type: "boolean", default: true },
    }, RELATED_ATTRS),
    [
      {
        type: "number",
        key: "per_page",
        label: __("Reviews per page", "yay-customer-reviews-woocommerce"),
        min: 1,
      },
      {
        type: "number",
        key: "min_rating",
        label: __("Minimum rating", "yay-customer-reviews-woocommerce"),
        min: 0,
        max: 5,
      },
      {
        type: "select",
        key: "layout",
        label: __("Layout", "yay-customer-reviews-woocommerce"),
        options: opts(["list", "grid", "masonry", "slider"]),
      },
      {
        type: "select",
        key: "sort_default",
        label: __("Default sort", "yay-customer-reviews-woocommerce"),
        options: opts(["date", "rating", "helpful"]),
      },
      {
        type: "toggle",
        key: "show_filters",
        label: __("Show filters bar", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_search",
        label: __("Show search bar", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "filter_rating",
        label: __("Filter: rating", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "filter_verified",
        label: __("Filter: verified", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "filter_media",
        label: __("Filter: media", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "filter_product",
        label: __("Filter: product", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_product",
        label: __("Show product name", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_author",
        label: __("Show author", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_date",
        label: __("Show date", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_verified",
        label: __("Show verified badge", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_badges",
        label: __("Show badges", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_media",
        label: __("Show media", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_media_wall",
        label: __(
          "Show media wall (all customer photos & videos)",
          "yay-customer-reviews-woocommerce",
        ),
      },
      {
        type: "toggle",
        key: "show_topics",
        label: __("Show review topics", "yay-customer-reviews-woocommerce"),
      },
    ].concat(RELATED_CONTROLS),
  );

  register(
    "yayreviews/product-rating",
    __("Product Rating", "yay-customer-reviews-woocommerce"),
    "star-filled",
    __(
      "Display the star rating for a product.",
      "yay-customer-reviews-woocommerce",
    ),
    {
      id: { type: "string", default: "" },
      show_overall: { type: "boolean", default: false },
    },
    [
      {
        type: "text",
        key: "id",
        label: __(
          "Product ID (empty = current product)",
          "yay-customer-reviews-woocommerce",
        ),
      },
      {
        type: "toggle",
        key: "show_overall",
        label: __(
          "Show overall rating count",
          "yay-customer-reviews-woocommerce",
        ),
      },
    ],
  );

  register(
    "yayreviews/review-form",
    __("Review Form", "yay-customer-reviews-woocommerce"),
    "edit-page",
    __(
      "Display the review submission form.",
      "yay-customer-reviews-woocommerce",
    ),
    {
      product_id: { type: "string", default: "auto" },
      order_item_id: { type: "integer", default: 0 },
      mode: { type: "string", default: "inline" },
      button_text: { type: "string", default: "" },
      button_class: { type: "string", default: "" },
      already_reviewed: { type: "string", default: "message" },
      redirect: { type: "string", default: "" },
      success_msg: { type: "string", default: "" },
      success_subtext: { type: "string", default: "" },
      already_reviewed_message: { type: "string", default: "" },
      edit_button_text: { type: "string", default: "" },
    },
    [
      {
        type: "text",
        key: "product_id",
        label: __(
          'Product ID ("auto" = current product)',
          "yay-customer-reviews-woocommerce",
        ),
      },
      {
        type: "select",
        key: "mode",
        label: __("Display mode", "yay-customer-reviews-woocommerce"),
        options: opts(["inline", "popup", "sidebar"]),
      },
      {
        type: "text",
        key: "button_text",
        label: __("Button text", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "text",
        key: "button_class",
        label: __("Button CSS class", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "select",
        key: "already_reviewed",
        label: __("If already reviewed", "yay-customer-reviews-woocommerce"),
        options: opts([
          "message",
          {
            label: __(
              "Display user reviews link",
              "yay-customer-reviews-woocommerce",
            ),
            value: "display_user_reviews_link",
          },
          "hide",
          {
            label: __("Allow new review", "yay-customer-reviews-woocommerce"),
            value: "allow_new_review",
          },
        ]),
      },
      {
        type: "text",
        key: "redirect",
        label: __(
          "Redirect URL after submit",
          "yay-customer-reviews-woocommerce",
        ),
      },
      {
        type: "text",
        key: "success_msg",
        label: __("Success message", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "text",
        key: "success_subtext",
        label: __("Success subtext", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "text",
        key: "already_reviewed_message",
        label: __(
          "Already reviewed message",
          "yay-customer-reviews-woocommerce",
        ),
      },
      {
        type: "text",
        key: "edit_button_text",
        label: __(
          "Edit review button text",
          "yay-customer-reviews-woocommerce",
        ),
      },
    ],
  );

  register(
    "yayreviews/testimonials",
    __("Testimonials", "yay-customer-reviews-woocommerce"),
    "format-quote",
    __("Display testimonials in a slider.", "yay-customer-reviews-woocommerce"),
    Object.assign({
      source: { type: "string", default: "product" },
      min_rating: { type: "integer", default: 4 },
      count: { type: "integer", default: 8 },
      product_id: { type: "string", default: "" },
      product_ids: { type: "string", default: "" },
      current_product: { type: "boolean", default: false },
      category: { type: "string", default: "" },
      autoplay: { type: "boolean", default: true },
      speed: { type: "integer", default: 5000 },
      show_product: { type: "boolean", default: true },
      show_verified: { type: "boolean", default: true },
      show_topics: { type: "boolean", default: true },
      excerpt_length: { type: "integer", default: 150 },
      slides_per_view: { type: "integer", default: 3 },
    }, RELATED_ATTRS),
    [
      {
        type: "multi-select",
        key: "source",
        label: __("Review source", "yay-customer-reviews-woocommerce"),
        options: opts([
          {
            label: __("Product reviews", "yay-customer-reviews-woocommerce"),
            value: "product",
          },
          {
            label: __("Store reviews", "yay-customer-reviews-woocommerce"),
            value: "store",
          },
        ]),
      },
      {
        type: "number",
        key: "min_rating",
        label: __("Minimum rating", "yay-customer-reviews-woocommerce"),
        min: 1,
        max: 5,
      },
      {
        type: "number",
        key: "count",
        label: __("Number of reviews", "yay-customer-reviews-woocommerce"),
        min: 1,
      },
      {
        type: "number",
        key: "slides_per_view",
        label: __("Slides per view", "yay-customer-reviews-woocommerce"),
        min: 1,
        max: 4,
      },
      {
        type: "number",
        key: "excerpt_length",
        label: __("Excerpt length (chars)", "yay-customer-reviews-woocommerce"),
        min: 50,
        max: 500,
      },
      {
        type: "toggle",
        key: "current_product",
        label: __(
          "Limit to the product being viewed",
          "yay-customer-reviews-woocommerce",
        ),
      },
      {
        type: "text",
        key: "product_id",
        label: __("Product ID (single)", "yay-customer-reviews-woocommerce"),
        disabledWhen: "current_product",
      },
      {
        type: "text",
        key: "product_ids",
        label: __(
          "Product IDs (comma-separated)",
          "yay-customer-reviews-woocommerce",
        ),
        disabledWhen: "current_product",
      },
      {
        type: "text",
        key: "category",
        label: __("Product category slug", "yay-customer-reviews-woocommerce"),
        disabledWhen: "current_product",
      },
      {
        type: "toggle",
        key: "autoplay",
        label: __("Autoplay", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "number",
        key: "speed",
        label: __("Autoplay speed (ms)", "yay-customer-reviews-woocommerce"),
        min: 1000,
        max: 15000,
      },
      {
        type: "toggle",
        key: "show_product",
        label: __("Show product name", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_verified",
        label: __("Show verified badge", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_topics",
        label: __("Show review topics", "yay-customer-reviews-woocommerce"),
      },
    ].concat(RELATED_CONTROLS),
  );

  register(
    "yayreviews/review-gallery",
    __("Review Gallery", "yay-customer-reviews-woocommerce"),
    "images-alt2",
    __(
      "Display a gallery of review photos and videos.",
      "yay-customer-reviews-woocommerce",
    ),
    {
      min_rating: { type: "integer", default: 4 },
      count: { type: "integer", default: 12 },
      product_id: { type: "string", default: "" },
      product_ids: { type: "string", default: "" },
      current_product: { type: "boolean", default: false },
      category: { type: "string", default: "" },
      autoplay: { type: "boolean", default: true },
      speed: { type: "integer", default: 4000 },
      slides_per_view: { type: "integer", default: 4 },
      excerpt_length: { type: "integer", default: 80 },
      show_topics: { type: "boolean", default: true },
    },
    [
      {
        type: "number",
        key: "min_rating",
        label: __("Minimum rating", "yay-customer-reviews-woocommerce"),
        min: 1,
        max: 5,
      },
      {
        type: "number",
        key: "count",
        label: __("Number of photos", "yay-customer-reviews-woocommerce"),
        min: 1,
      },
      {
        type: "number",
        key: "slides_per_view",
        label: __("Slides per view", "yay-customer-reviews-woocommerce"),
        min: 1,
        max: 6,
      },
      {
        type: "number",
        key: "excerpt_length",
        label: __("Excerpt length (chars)", "yay-customer-reviews-woocommerce"),
        min: 20,
        max: 200,
      },
      {
        type: "toggle",
        key: "current_product",
        label: __(
          "Limit to the product being viewed",
          "yay-customer-reviews-woocommerce",
        ),
      },
      {
        type: "text",
        key: "product_id",
        label: __("Product ID (single)", "yay-customer-reviews-woocommerce"),
        disabledWhen: "current_product",
      },
      {
        type: "text",
        key: "product_ids",
        label: __(
          "Product IDs (comma-separated)",
          "yay-customer-reviews-woocommerce",
        ),
        disabledWhen: "current_product",
      },
      {
        type: "text",
        key: "category",
        label: __("Product category slug", "yay-customer-reviews-woocommerce"),
        disabledWhen: "current_product",
      },
      {
        type: "toggle",
        key: "autoplay",
        label: __("Autoplay", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "number",
        key: "speed",
        label: __("Autoplay speed (ms)", "yay-customer-reviews-woocommerce"),
        min: 1000,
        max: 15000,
      },
      {
        type: "toggle",
        key: "show_topics",
        label: __("Show review topics", "yay-customer-reviews-woocommerce"),
      },
    ],
  );

  register(
    "yayreviews/review-overall",
    __("Review Overall", "yay-customer-reviews-woocommerce"),
    "chart-bar",
    __(
      "Display an overall rating across multiple products.",
      "yay-customer-reviews-woocommerce",
    ),
    {
      product_ids: { type: "string", default: "" },
      layout: { type: "string", default: "classic" },
      card_bg: { type: "string", default: "" },
      text_color: { type: "string", default: "" },
      accent_color: { type: "string", default: "" },
    },
    [
      {
        type: "text",
        key: "product_ids",
        label: __(
          "Product IDs (comma-separated, empty = all)",
          "yay-customer-reviews-woocommerce",
        ),
      },
      {
        // Values mirror RatingSummaryService::LAYOUTS; labels match the admin widget builder.
        type: "select",
        key: "layout",
        label: __("Layout", "yay-customer-reviews-woocommerce"),
        options: [
          { value: "classic", label: __("Classic — score card + bars", "yay-customer-reviews-woocommerce") },
          { value: "ring", label: __("Ring gauge", "yay-customer-reviews-woocommerce") },
          { value: "badge", label: __("Trust badge — compact, no bars", "yay-customer-reviews-woocommerce") },
          { value: "hero", label: __("Hero band — full-width accent", "yay-customer-reviews-woocommerce") },
          { value: "histogram", label: __("Histogram — vertical bars", "yay-customer-reviews-woocommerce") },
        ],
      },
      {
        type: "text",
        key: "card_bg",
        label: __("Card background color, hex (hero band: the band itself; empty = layout default)", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "text",
        key: "text_color",
        label: __("Text color, hex (empty = layout default)", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "text",
        key: "accent_color",
        label: __("Accent color, hex (bars, ring, histogram columns, badge border; empty = default)", "yay-customer-reviews-woocommerce"),
      },
    ],
  );

  register(
    "yayreviews/review-summary",
    __("Review Summary", "yay-customer-reviews-woocommerce"),
    "chart-pie",
    __(
      "Display an AI-powered review summary.",
      "yay-customer-reviews-woocommerce",
    ),
    {
      product_id: { type: "string", default: "" },
    },
    [
      {
        type: "text",
        key: "product_id",
        label: __(
          "Product ID (empty = current product)",
          "yay-customer-reviews-woocommerce",
        ),
      },
    ],
  );

  register(
    "yayreviews/ugc-media",
    __("UGC Media", "yay-customer-reviews-woocommerce"),
    "format-video",
    __(
      "Display a user-generated content media gallery.",
      "yay-customer-reviews-woocommerce",
    ),
    {
      media_type: { type: "string", default: "both" },
      min_rating: { type: "integer", default: 1 },
      count: { type: "integer", default: 20 },
      product_ids: { type: "string", default: "" },
      current_product: { type: "boolean", default: false },
      columns: { type: "integer", default: 4 },
      layout: { type: "string", default: "grid" },
      button: { type: "string", default: "both" },
      show_topics: { type: "boolean", default: true },
    },
    [
      {
        type: "select",
        key: "media_type",
        label: __("Media type", "yay-customer-reviews-woocommerce"),
        options: opts(["both", "images", "videos"]),
      },
      {
        type: "select",
        key: "layout",
        label: __("Layout", "yay-customer-reviews-woocommerce"),
        options: opts(["grid", "masonry"]),
      },
      {
        type: "select",
        key: "button",
        label: __("Action buttons", "yay-customer-reviews-woocommerce"),
        options: opts([
          {
            label: __("Shop Now + Buy Now", "yay-customer-reviews-woocommerce"),
            value: "both",
          },
          {
            label: __("Shop Now only", "yay-customer-reviews-woocommerce"),
            value: "shop_now",
          },
          {
            label: __("Buy Now only", "yay-customer-reviews-woocommerce"),
            value: "buy_now",
          },
        ]),
      },
      {
        type: "number",
        key: "columns",
        label: __("Columns", "yay-customer-reviews-woocommerce"),
        min: 1,
        max: 8,
      },
      {
        type: "number",
        key: "count",
        label: __("Number of items", "yay-customer-reviews-woocommerce"),
        min: 1,
      },
      {
        type: "number",
        key: "min_rating",
        label: __("Minimum rating", "yay-customer-reviews-woocommerce"),
        min: 1,
        max: 5,
      },
      {
        type: "toggle",
        key: "current_product",
        label: __(
          "Limit to the product being viewed",
          "yay-customer-reviews-woocommerce",
        ),
      },
      {
        type: "text",
        key: "product_ids",
        label: __(
          "Product IDs (comma-separated)",
          "yay-customer-reviews-woocommerce",
        ),
        disabledWhen: "current_product",
      },
      {
        type: "toggle",
        key: "show_topics",
        label: __("Show review topics", "yay-customer-reviews-woocommerce"),
      },
    ],
  );

  register(
    "yayreviews/store-reviews",
    __("Store Reviews", "yay-customer-reviews-woocommerce"),
    "store",
    __("Display store reviews.", "yay-customer-reviews-woocommerce"),
    {
      vendor_id: { type: "integer", default: 0 },
      per_page: { type: "integer", default: 10 },
      min_rating: { type: "integer", default: 0 },
      show_summary: { type: "boolean", default: true },
      show_media_gallery: { type: "boolean", default: true },
      media_preview_count: { type: "integer", default: 6 },
      show_review_button: { type: "boolean", default: true },
      review_button_text: { type: "string", default: "" },
    },
    [
      {
        type: "number",
        key: "vendor_id",
        label: __(
          "Vendor ID (0 = main store)",
          "yay-customer-reviews-woocommerce",
        ),
        min: 0,
      },
      {
        type: "number",
        key: "per_page",
        label: __("Reviews per page", "yay-customer-reviews-woocommerce"),
        min: 1,
      },
      {
        type: "number",
        key: "min_rating",
        label: __("Minimum rating", "yay-customer-reviews-woocommerce"),
        min: 0,
        max: 5,
      },
      {
        type: "toggle",
        key: "show_summary",
        label: __("Show rating summary", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_media_gallery",
        label: __("Show media gallery", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "number",
        key: "media_preview_count",
        label: __("Media preview count", "yay-customer-reviews-woocommerce"),
        min: 1,
      },
      {
        type: "toggle",
        key: "show_review_button",
        label: __("Show review button", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "text",
        key: "review_button_text",
        label: __("Review button text", "yay-customer-reviews-woocommerce"),
      },
    ],
  );

  register(
    "yayreviews/nuggets",
    __("Nuggets Showcase", "yay-customer-reviews-woocommerce"),
    "format-quote",
    __(
      "Display highlighted review excerpts as social proof.",
      "yay-customer-reviews-woocommerce",
    ),
    {
      review_types: { type: "string", default: "all" },
      layout: { type: "string", default: "slider" },
      columns: { type: "integer", default: 3 },
      limit: { type: "integer", default: 10 },
      product: { type: "integer", default: 0 },
      card_bg: { type: "string", default: "#fbfbfb" },
      text_color: { type: "string", default: "#111111" },
      accent_color: { type: "string", default: "#686868" },
      show_reviewer: { type: "boolean", default: true },
      show_avatar: { type: "boolean", default: false },
      show_product: { type: "boolean", default: false },
      show_topics: { type: "boolean", default: true },
    },
    [
      {
        type: "select",
        key: "review_types",
        label: __("Show nuggets from", "yay-customer-reviews-woocommerce"),
        options: [
          { value: "all", label: __("Both", "yay-customer-reviews-woocommerce") },
          { value: "product", label: __("Product reviews", "yay-customer-reviews-woocommerce") },
          { value: "store", label: __("Store reviews", "yay-customer-reviews-woocommerce") },
        ],
      },
      {
        // Values mirror NuggetsShortcode::LAYOUTS; labels match the admin widget builder.
        type: "select",
        key: "layout",
        label: __("Layout", "yay-customer-reviews-woocommerce"),
        options: [
          { value: "slider", label: __("Slider — minimal card", "yay-customer-reviews-woocommerce") },
          { value: "grid", label: __("Grid — minimal card", "yay-customer-reviews-woocommerce") },
          { value: "masonry", label: __("Masonry — minimal card", "yay-customer-reviews-woocommerce") },
          { value: "highlight", label: __("Highlighter — marker wall", "yay-customer-reviews-woocommerce") },
          { value: "bubble", label: __("Speech bubbles — masonry", "yay-customer-reviews-woocommerce") },
          { value: "editorial", label: __("Editorial pull-quote — slider", "yay-customer-reviews-woocommerce") },
          { value: "spotlight", label: __("Product spotlight — slider", "yay-customer-reviews-woocommerce") },
          { value: "sticky", label: __("Sticky notes — grid", "yay-customer-reviews-woocommerce") },
        ],
      },
      {
        type: "number",
        key: "columns",
        label: __(
          "Columns (grid, masonry, highlighter, bubbles, sticky notes)",
          "yay-customer-reviews-woocommerce",
        ),
        min: 1,
        max: 4,
      },
      {
        type: "number",
        key: "limit",
        label: __("Max nuggets", "yay-customer-reviews-woocommerce"),
        min: 1,
        max: 50,
      },
      {
        type: "number",
        key: "product",
        label: __(
          "Product ID (0 = all products)",
          "yay-customer-reviews-woocommerce",
        ),
        min: 0,
      },
      {
        type: "text",
        key: "card_bg",
        label: __(
          "Card background color (unused by highlighter & editorial)",
          "yay-customer-reviews-woocommerce",
        ),
      },
      {
        type: "text",
        key: "text_color",
        label: __("Text color", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "text",
        key: "accent_color",
        label: __("Accent color", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_reviewer",
        label: __("Show reviewer name", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_avatar",
        label: __("Show reviewer avatar", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_product",
        label: __(
          "Show product (spotlight always shows it)",
          "yay-customer-reviews-woocommerce",
        ),
      },
      {
        type: "toggle",
        key: "show_topics",
        label: __("Show review topics", "yay-customer-reviews-woocommerce"),
      },
    ],
  );

  register(
    "yayreviews/store-review-form",
    __("Store Review Form", "yay-customer-reviews-woocommerce"),
    "edit",
    __(
      "Display the store review submission form.",
      "yay-customer-reviews-woocommerce",
    ),
    {
      vendor_id: { type: "integer", default: 0 },
      title: { type: "string", default: "" },
      show_title: { type: "boolean", default: true },
      redirect_url: { type: "string", default: "" },
    },
    [
      {
        type: "number",
        key: "vendor_id",
        label: __(
          "Vendor ID (0 = main store)",
          "yay-customer-reviews-woocommerce",
        ),
        min: 0,
      },
      {
        type: "text",
        key: "title",
        label: __("Form title", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "toggle",
        key: "show_title",
        label: __("Show form title", "yay-customer-reviews-woocommerce"),
      },
      {
        type: "text",
        key: "redirect_url",
        label: __(
          "Redirect URL after submit",
          "yay-customer-reviews-woocommerce",
        ),
      },
    ],
  );
  // QR widgets — attribute defaults mirror AbstractQrShortcode::COMMON_DEFAULTS
  // (the source of truth) and Premium\Blocks\BlockAttributes::qr_common().
  var QR_ATTRIBUTES = {
    size: { type: "integer", default: 160 },
    caption: { type: "string", default: "" },
    show_link: { type: "boolean", default: true },
    show_copy: { type: "boolean", default: false },
    card_bg: { type: "string", default: "" },
    text_color: { type: "string", default: "" },
    accent_color: { type: "string", default: "" },
  };
  var QR_CONTROLS = [
    {
      type: "number",
      key: "size",
      label: __("Size (px, 80\u2013512)", "yay-customer-reviews-woocommerce"),
      min: 80,
      max: 512,
    },
    {
      type: "text",
      key: "caption",
      label: __("Caption", "yay-customer-reviews-woocommerce"),
    },
    {
      type: "toggle",
      key: "show_link",
      label: __("Show the link under the code", "yay-customer-reviews-woocommerce"),
    },
    {
      type: "toggle",
      key: "show_copy",
      label: __("Show \"Copy link\" button", "yay-customer-reviews-woocommerce"),
    },
    {
      type: "text",
      key: "card_bg",
      label: __("Card background color, hex (empty = transparent)", "yay-customer-reviews-woocommerce"),
    },
    {
      type: "text",
      key: "text_color",
      label: __("Text color, hex (empty = inherit)", "yay-customer-reviews-woocommerce"),
    },
    {
      type: "text",
      key: "accent_color",
      label: __("QR color, hex (keep it dark on a light background so cameras can read it)", "yay-customer-reviews-woocommerce"),
    },
  ];

  register(
    "yayreviews/review-qr",
    __("Review QR Code", "yay-customer-reviews-woocommerce"),
    "smartphone",
    __(
      "QR code that opens a single review's page (/reviews/{id}) — for print, signage or inserts.",
      "yay-customer-reviews-woocommerce",
    ),
    Object.assign({ review_id: { type: "string", default: "" } }, QR_ATTRIBUTES),
    [
      {
        type: "text",
        key: "review_id",
        label: __("Review ID (the comment ID of an approved review)", "yay-customer-reviews-woocommerce"),
      },
    ].concat(QR_CONTROLS),
  );

  register(
    "yayreviews/new-review-qr",
    __("Write a Review QR Code", "yay-customer-reviews-woocommerce"),
    "smartphone",
    __(
      "QR code that opens the write-a-review page (/reviews/new) — for packaging, receipts or signage.",
      "yay-customer-reviews-woocommerce",
    ),
    Object.assign({ product_id: { type: "string", default: "" } }, QR_ATTRIBUTES),
    [
      {
        type: "text",
        key: "product_id",
        label: __("Product ID (empty = current product, or the storewide picker elsewhere)", "yay-customer-reviews-woocommerce"),
      },
    ].concat(QR_CONTROLS),
  );
})();
