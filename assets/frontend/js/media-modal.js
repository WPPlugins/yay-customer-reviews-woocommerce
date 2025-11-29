jQuery(document).ready(function ($) {
  async function fetchAllMediaReviews() {
    const response = await $.ajax({
      url: window.yayrevMediaModal.ajax_url,
      type: "POST",
      data: {
        action: "yayrev_all_media_reviews",
        nonce: window.yayrevMediaModal.nonce,
        product_id: window.yayrevMediaModal.product_id,
      },
    });
    window.yayrevMediaReviews = response.data.reviews ?? [];
  }

  let currentCommentDetails = null;

  $(document).on("click", ".yayrev-review__media-item", async function () {
    openReviewDetailsPortal();
    const commentId = $(this).data("comment-id");
    const mediaIndex = $(this).data("index");
    if (window.yayrevMediaReviews == null) {
      $(".yayrev-review-details-portal")
        .find(".yayrev-modal-content")
        .html("<div class='yayrev-modal-loading'></div>");
      await fetchAllMediaReviews();
    }
    const comment = window.yayrevMediaReviews.find(
      (comment) => comment.id == commentId
    );

    if (currentCommentDetails) {
      currentCommentDetails.destroy();
    }

    currentCommentDetails = new CommentDetails(comment, mediaIndex);
    currentCommentDetails.renderHtml();
  });

  $(document).on("keydown", function (e) {
    if (e.key === "Escape") {
      closePortal();
    }
  });

  $(".yayrev-modal-backdrop").on("click", function (e) {
    closePortal();
  });

  $(document).on("click", ".yayrev-view-all-media", async function () {
    openAllMediaPortal();
    if (window.yayrevMediaReviews == null) {
      $(".yayrev-all-media-portal .yayrev-modal-content").html(
        "<div class='yayrev-modal-loading'></div>"
      );
      await fetchAllMediaReviews();
    }
    const allMedias = window.yayrevMediaReviews
      .filter((review) => review.medias.length > 0)
      .reduce((acc, review) => {
        return acc.concat(
          review.medias.map((media, index) => ({
            ...media,
            review_id: review.id,
            index: index,
            review_id: review.id,
          }))
        );
      }, []);
    $(".yayrev-all-media-portal .yayrev-modal-content").html(`
      <div class="yayrev-all-media-modal__list">
      ${allMedias
        .map((media) => {
          return `
          <div class="yayrev-media-card yayrev-review__media-item" data-comment-id="${
            media.review_id
          }" data-index="${media.index}" data-type="${media.type}">
            <div class="yayrev-media-card-wrapper">
              <div class="yayrev-media-card-inner">
                ${
                  media.type === "video"
                    ? `
                  <img class="yayrev-media-card__video-thumbnail" src="${window.yayrevMediaModal.plugin_url}assets/frontend/img/video-thumbnail.png" alt="Media preview" data-src="${media.url}" />
                  <div class="yayrev-media-card__video-details"></div>
                `
                    : `
                  <img src="${media.url}" alt="Media preview" data-src="${media.url}" />
                `
                }
              </div>
            </div>
          </div>
        `;
        })
        .join("")}
      </div>
      `);

    $(document).trigger("yayrev-load-video-thumbnail");
  });

  class CommentDetails {
    constructor(comment, mediaIndex = 0) {
      this.selectors = {
        container: ".yayrev-review-details-portal",
      };
      this.init(comment, mediaIndex);
    }

    init(comment, mediaIndex) {
      this.nextCommentIndex = null;
      this.prevCommentIndex = null;
      this.comment = comment;
      this.previewMedia = this.comment.medias[mediaIndex];
      this.previewMediaIndex = mediaIndex;
      const currentCommentIndex = window.yayrevMediaReviews.findIndex(
        (review) => review.id == this.comment.id
      );
      if (currentCommentIndex > 0) {
        this.prevCommentIndex = currentCommentIndex - 1;
      }
      if (currentCommentIndex < window.yayrevMediaReviews.length - 1) {
        this.nextCommentIndex = currentCommentIndex + 1;
      }

      this.initHandlers();
    }

    initHandlers() {
      this.navigatePreviewMediaHandler = this.onNavigatePreviewMedia.bind(this);
      this.changePreviewMediaHandler = this.onChangePreviewMedia.bind(this);
      $(document).on(
        "click",
        ".yayrev-review-details__media-preview-arrow",
        this.navigatePreviewMediaHandler
      );
      $(document).on(
        "click",
        ".yayrev-modal-comment-medias-preview-item",
        this.changePreviewMediaHandler
      );
    }

    getFiles() {
      return this.comment.files;
    }

    renderArrow(isPrev = false) {
      return `
        <div class="yayrev-nav-arrow yayrev-nav-${
          isPrev ? "prev" : "next"
        } yayrev-review-details__media-preview-arrow" aria-label="${isPrev ? "Previous media" : "Next media"}">
          ${
            isPrev
              ? `
            <svg width="7" height="12" viewBox="0 0 7 12" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M6 11L1 6L6 1" stroke="#D3DCE5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path></svg>
          `
              : `
            <svg width="7" height="12" viewBox="0 0 7 12" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M1 1L6 6L1 11" stroke="#D3DCE5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path></svg>
          `
          }
        </div>
      `;
    }

    renderAuthorAvatar() {
      return `<div class="yayrev-review-details__review-author-avatar">
              <img src="${this.comment.avatar_url}" alt="${this.comment.author}" />
            </div>`;
    }

    renderAuthorName() {
      return `<div class="yayrev-review-details__review-author-name">${this.comment.author}</div>`;
    }

    renderVerifiedOwner() {
      if (this.comment.verified_owner) {
        return `<div class="yayrev-review-details__review-verified-owner">${this.comment.verified_owner}</div>`;
      }
      return "";
    }

    renderCommentDate() {
      return `<div class="yayrev-review-details__review-date">${this.comment.comment_date}</div>`;
    }

    renderRating() {
      return `<div class="yayrev-review-details__review-rating">${this.comment.rating}</div>`;
    }

    renderReviewInfo() {
      return `
        <div class="yayrev-review-details__review-info">
          <div class="yayrev-review-details__review-author">
            ${this.renderAuthorAvatar()}
            <div class="yayrev-review-details__review-author__info">
              ${this.renderAuthorName()}
              ${this.renderVerifiedOwner()}
            </div>
          </div>
          ${this.renderRating()}
          ${this.renderCommentDate()}
        </div>
      `;
    }

    renderReviewDetails() {
      return `
        <div class="yayrev-review-details__review-details">
          ${this.renderCommentTitle()}
          ${this.renderCommentContent()}
        </div>
      `;
    }

    renderCommentTitle() {
      if (this.comment.title) {
        return `<div class="yayrev-review-details__review-title">${this.comment.title}</div>`;
      }
      return "";
    }

    renderCommentContent() {
      if (this.comment.content) {
        return `<div class="yayrev-review-details__review-content">${this.comment.content}</div>`;
      }
      return "";
    }

    renderMedias() {
      return `
        <div class="yayrev-review-details__media-list">
          ${this.comment.medias
            .map((file, fileIndex) => {
              return `
              <div class="yayrev-modal-comment-medias-preview-item yayrev-media-card ${
                this.previewMediaIndex == fileIndex ? "active" : ""
              }" data-index="${fileIndex}" data-type="video">
								<div class="yayrev-media-card-wrapper">
									<div class="yayrev-media-card-inner">
                  ${
                    file.type === "video"
                      ? `
										<img class="yayrev-media-card__video-thumbnail" src="${window.yayrevMediaModal.plugin_url}assets/frontend/img/video-thumbnail.png" alt="Media preview" data-src="${file.url}" />
										<div class="yayrev-media-card__video-details"></div>
                  `
                      : `
                  <img src="${file.url}" alt="Media preview" data-src="${file.url}" />
                  `
                  }
									</div>
								</div>
							</div>
            `;
            })
            .join("")}
        </div>
      `;
    }

    renderMediaPreview() {
      return `
        <div class="yayrev-review-details__media-preview-item">
          ${
            this.previewMedia.type === "video"
              ? `
              <video controls><source src="${this.previewMedia.url}" type="video/mp4" />
           `
              : `
            <img src="${this.previewMedia.url}" alt="Media preview">
            `
          } 
        </div>
      `;
    }

    changeActiveMedia(mediaIndex) {
      if (mediaIndex < 0 || mediaIndex >= this.comment.medias.length) {
        return;
      }

      this.previewMediaIndex = mediaIndex;
      this.previewMedia = this.comment.medias[this.previewMediaIndex];

      if (this.previewMedia.type === "video") {
        $(this.selectors.container).find(
          ".yayrev-review-details__media-preview-item"
        ).html(`
            <video controls><source src="${this.previewMedia.url}" type="video/mp4" />
           `);
      } else {
        $(this.selectors.container).find(
          ".yayrev-review-details__media-preview-item"
        ).html(`
            <img src="${this.previewMedia.url}" alt="Media preview">
          `);
      }

      $(this.selectors.container)
        .find(
          ".yayrev-review-details__media-list .yayrev-modal-comment-medias-preview-item"
        )
        .removeClass("active");
      $(this.selectors.container)
        .find(
          `.yayrev-review-details__media-list .yayrev-modal-comment-medias-preview-item[data-index="${mediaIndex}"]`
        )
        .addClass("active");

      this.updateNavigationArrows();
    }

    updateNavigationArrows() {
      const prevArrow = $(this.selectors.container).find(".yayrev-nav-prev");
      const nextArrow = $(this.selectors.container).find(".yayrev-nav-next");
      if (this.previewMediaIndex == 0 && this.prevCommentIndex == null) {
        prevArrow.hide();
      } else {
        prevArrow.show();
      }
      if (
        this.previewMediaIndex == this.comment.medias.length - 1 &&
        this.nextCommentIndex == null
      ) {
        nextArrow.hide();
      } else {
        nextArrow.show();
      }
    }

    onNavigatePreviewMedia(e) {
      const target = $(e.currentTarget);
      let targetIndex = this.previewMediaIndex;
      const isPrev = target.hasClass("yayrev-nav-prev");
      const isNext = target.hasClass("yayrev-nav-next");
      if (isPrev) {
        targetIndex--;
      } else if (isNext) {
        targetIndex++;
      }

      if (targetIndex >= 0 && targetIndex < this.comment.medias.length) {
        this.changeActiveMedia(targetIndex);
      } else {
        let startMediaIndex = 0;
        if (isPrev && this.prevCommentIndex != null) {
          startMediaIndex =
            window.yayrevMediaReviews[this.prevCommentIndex].medias.length - 1;
          this.changeComment(this.prevCommentIndex, startMediaIndex);
        }
        if (isNext && this.nextCommentIndex != null) {
          this.changeComment(this.nextCommentIndex, startMediaIndex);
        }
      }
    }

    onChangePreviewMedia(e) {
      const target = $(e.currentTarget);
      this.changeActiveMedia(target.data("index"));
    }

    renderHtml() {
      $(this.selectors.container).find(".yayrev-modal-content").html(`
          <div class="yayrev-review-details__media-preview">
            ${this.renderArrow(true)}
            ${this.renderMediaPreview()}
            ${this.renderArrow(false)}
          </div>
          <div class="yayrev-review-details__main">
            ${this.renderReviewInfo()}
            ${this.renderReviewDetails()}
            ${this.renderMedias()}
          </div>
      `);
      this.updateNavigationArrows();
      $(document).trigger("yayrev-load-video-thumbnail");
    }

    destroy() {
      $(document).off(
        "click",
        ".yayrev-review-details__media-preview-arrow",
        this.navigatePreviewMediaHandler
      );
      $(document).off(
        "click",
        ".yayrev-modal-comment-medias-preview-item",
        this.changePreviewMediaHandler
      );
    }

    changeComment(commentIndex, mediaIndex = 0) {
      if (commentIndex == null) {
        return;
      }

      this.destroy();
      this.init(window.yayrevMediaReviews[commentIndex], mediaIndex);
      this.renderHtml();
    }
  }

  function openReviewDetailsPortal() {
    closePortal();
    $(".yayrev-review-details-portal").show();
    $(".yayrev-review-details-portal").fadeIn(300);
    $(document.body).css("overflow", "hidden");
  }

  function openAllMediaPortal() {
    closePortal();
    $(".yayrev-all-media-portal").show();
    $(".yayrev-all-media-portal").fadeIn(300);
    $(document.body).css("overflow", "hidden");
  }

  function closePortal() {
    $(".yayrev-portal").hide();
    $(document.body).css("overflow", "");
  }

  function formatDuration(seconds) {
    const mins = Math.floor(seconds / 60);
    const secs = Math.floor(seconds % 60);
    return `${mins}:${secs.toString().padStart(2, "0")}`;
  }

  $(document).on("yayrev-load-video-thumbnail", createVideoThumbnail);

  function createVideoThumbnail() {
    const videoThumbnails = $(".yayrev-media-card__video-thumbnail");

    videoThumbnails.each(function () {
      const videoThumbnail = $(this);
      const parent = videoThumbnail.parent();
      const video = document.createElement("video");
      video.src = videoThumbnail.attr("data-src");
      video.preload = "metadata";
      video.onloadedmetadata = function () {
        video.currentTime = 1;
      };
      video.onseeked = function () {
        const canvas = document.createElement("canvas");
        canvas.width = 600; // 6rem = 96px
        canvas.height = 600;
        const ctx = canvas.getContext("2d");
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        const thumbnailUrl = canvas.toDataURL();
        const duration = formatDuration(video.duration);
        videoThumbnail.attr("src", thumbnailUrl);
        let overlay = `
          <span>
            <!-- Play icon SVG -->
            <svg width="14" height="9" viewBox="0 0 14 9" fill="none" xmlns="http://www.w3.org/2000/svg">
            <g filter="url(#filter0_d_39_626)">
            <path d="M13.4167 0.504904C13.0636 0.359374 12.6572 0.439757 12.3868 0.70873L10.5865 2.50045V1.40838C10.5865 0.630678 9.95286 0 9.17123 0H1.41532C0.633717 0 0 0.630678 0 1.40838V6.59162C0 7.36932 0.633717 8 1.41532 8H9.17123C9.95286 8 10.5865 7.36932 10.5865 6.59162V5.49951L12.3868 7.29124C12.5678 7.4712 12.8093 7.56685 13.0553 7.56685C13.177 7.56685 13.2998 7.54327 13.4167 7.4951C13.7697 7.34953 14 7.00668 14 6.6263V1.37367C14 0.993287 13.7697 0.650435 13.4167 0.504904ZM6.6517 4.36487L4.72266 5.83976C4.64038 5.90278 4.54091 5.93499 4.44095 5.93499C4.37136 5.93499 4.30149 5.91941 4.23662 5.88758C4.07867 5.81016 3.97867 5.65019 3.97867 5.47489V2.52508C3.97867 2.34974 4.07867 2.18981 4.23662 2.11242C4.39463 2.03492 4.58303 2.05343 4.72263 2.16024L6.65167 3.6351C6.76561 3.72219 6.83237 3.85704 6.83237 3.99997C6.8324 4.14292 6.76565 4.27777 6.6517 4.36487Z" fill="white"/>
            </g>
            <defs>
            <filter id="filter0_d_39_626" x="0" y="0" width="14" height="9" filterUnits="userSpaceOnUse" color-interpolation-filters="sRGB">
            <feFlood flood-opacity="0" result="BackgroundImageFix"/>
            <feColorMatrix in="SourceAlpha" type="matrix" values="0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 127 0" result="hardAlpha"/>
            <feOffset dy="1"/>
            <feColorMatrix type="matrix" values="0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0.1 0"/>
            <feBlend mode="normal" in2="BackgroundImageFix" result="effect1_dropShadow_39_626"/>
            <feBlend mode="normal" in="SourceGraphic" in2="effect1_dropShadow_39_626" result="shape"/>
            </filter>
            </defs>
            </svg>
          </span>
          <span>${duration || "0:00"}</span>
      `;
        const videoOverlay = $(parent).find(
          ".yayrev-media-card__video-details"
        );
        if (videoOverlay.length > 0) {
          $(videoOverlay[0]).html(overlay);
        }
        videoThumbnail.removeClass();
      };
    });
  }

  createVideoThumbnail();
});
