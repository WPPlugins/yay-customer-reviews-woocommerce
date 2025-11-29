/**
 * Comment count
 */
jQuery(document).ready(function ($) {
  const commentInput = $(".comment-form-comment");
  //Create a textcount for commentInput
  if (commentInput) {
    //Add event listener to the commentInput
    commentInput.find("textarea").on("input", function () {
      const textCount = document.querySelector(
        ".yayrev-review-content-count .current-count"
      );
      textCount.innerHTML = `${$(this).val().length}`;
    });
  }
});

/**
 * Upload media
 */
jQuery(document).ready(function ($) {
  // Helper function to validate file type
  function isValidFileType(file, acceptTypes) {
    const fileType = file.type;
    return acceptTypes.split(",").some((type) => {
      const trimmedType = type.trim();
      // Handle wildcard types like 'video/*'
      if (trimmedType.endsWith("/*")) {
        const category = trimmedType.split("/")[0];
        return fileType.startsWith(category + "/");
      }
      return fileType === trimmedType;
    });
  }

  const fileInput = document.getElementById("yayrev-file-input");
  const grid = document.querySelector(".yayrev-upload-media__upload-list");
  let yayReviewsFilesArr = [];
  let renderedFilesCount = 0;

  function formatDuration(seconds) {
    const mins = Math.floor(seconds / 60);
    const secs = Math.floor(seconds % 60);
    return `${mins}:${secs.toString().padStart(2, "0")}`;
  }

  function createVideoThumbnail(file) {
    return new Promise((resolve) => {
      const video = document.createElement("video");
      video.preload = "metadata";
      video.onloadedmetadata = function () {
        video.currentTime = 1;
      };
      video.onseeked = function () {
        const canvas = document.createElement("canvas");
        canvas.width = 96;
        canvas.height = 96;
        const ctx = canvas.getContext("2d");
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        const thumbnailUrl = canvas.toDataURL();
        const duration = formatDuration(video.duration);
        URL.revokeObjectURL(video.src);
        resolve({ thumbnailUrl, duration });
      };
      video.src = URL.createObjectURL(file);
    });
  }

  async function createThumbnail(file) {
    if (file.type.startsWith("video/")) {
      return await createVideoThumbnail(file);
    } else {
      return { thumbnailUrl: URL.createObjectURL(file) };
    }
  }

  async function renderThumbnails() {
    for (let i = renderedFilesCount; i < yayReviewsFilesArr.length; i++) {
      const file = yayReviewsFilesArr[i];
      const { thumbnailUrl, duration } = await createThumbnail(file);

      let overlay = "";
      if (file.type.startsWith("video/")) {
        overlay = `
          <div class="yayrev-media-card__video-details">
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
          </div>
        `;
      }

      const card = document.createElement("div");
      card.className = "yayrev-upload-media__upload-item yayrev-media-card";
      card.innerHTML = `
        <div class="yayrev-media-card-wrapper">
          <div class="yayrev-media-card-inner">
            <img src="${thumbnailUrl}" alt="preview" data-file-type="${file.type}">
            ${overlay}
          </div>
        </div>
        <button type="button" class="yayrev-upload-media__upload-item-remove"  data-index="${i}">&times;</button>
      `;
      grid.insertBefore(card, grid.lastElementChild);
    }
    renderedFilesCount = yayReviewsFilesArr.length;

    // Hide upload card if max files reached
    const uploadCard = grid.querySelector(".yayrev-upload-button");
    if (
      uploadCard &&
      yayrev.max_upload_files &&
      yayrev.max_upload_files !== ""
    ) {
      uploadCard.style.display =
        yayReviewsFilesArr.length >= parseInt(yayrev.max_upload_files)
          ? "none"
          : "flex";
    }
  }

  // Handle delete button clicks
  $(document).on(
    "click",
    ".yayrev-upload-media__upload-item-remove",
    function (e) {
      e.preventDefault();
      e.stopPropagation();
      const idx = parseInt($(this).data("index"));
      removeFile(idx);
    }
  );

  function removeFile(idx) {
    // Remove the thumbnail element
    const thumbCards = grid.querySelectorAll(
      ".yayrev-upload-media__upload-item"
    );
    if (thumbCards[idx]) {
      thumbCards[idx].remove();
    }

    // Remove from array
    yayReviewsFilesArr.splice(idx, 1);
    renderedFilesCount--;

    // Update indices for remaining thumbnails
    thumbCards.forEach((card, index) => {
      if (index > idx) {
        const button = card.querySelector("button");
        if (button) {
          button.setAttribute("data-index", index - 1);
        }
      }
    });

    // Update the file input with remaining files
    const dataTransfer = new DataTransfer();
    yayReviewsFilesArr.forEach(function (file) {
      dataTransfer.items.add(file);
    });
    fileInput.files = dataTransfer.files;

    // Show upload card if below max
    const uploadCard = grid.querySelector(".yayrev-upload-button");
    if (
      uploadCard &&
      yayrev.max_upload_files &&
      yayrev.max_upload_files !== ""
    ) {
      uploadCard.style.display =
        yayReviewsFilesArr.length >= parseInt(yayrev.max_upload_files)
          ? "none"
          : "flex";
    }
  }

  // Handle file drop functionality
  window.handleFileDrop = function (event) {
    const dropzone = event.currentTarget;
    const accept = dropzone.dataset.accept;
    const files = event.dataTransfer.files;

    // Create a new FileList object
    const dataTransfer = new DataTransfer();
    let hasValidFiles = false;

    // Check each file's type
    for (let i = 0; i < files.length; i++) {
      const file = files[i];

      // Check if file type is accepted
      if (isValidFileType(file, accept)) {
        dataTransfer.items.add(file);
        hasValidFiles = true;
      } else {
        alert("File type not supported: " + file.name);
      }
    }

    // Only proceed if there are valid files
    if (hasValidFiles) {
      // Update the file input with the new files
      fileInput.files = dataTransfer.files;

      // Trigger change event
      const changeEvent = new Event("change", { bubbles: true });
      fileInput.dispatchEvent(changeEvent);
    }
  };

  if (jQuery("#yayrev-file-input").closest("form").length) {
    jQuery("#yayrev-file-input").closest("form")[0].encoding =
      "multipart/form-data";
  }

  // Add form validation
  $("form.comment-form").on("submit", function (e) {
    const commentParent = $(this).find("[name='comment_parent']").val();
    const isReply = commentParent && commentParent !== "0";

    if (!isReply) {
      const rating = $(this).find("[name='rating']").val();
      if (!rating) {
        alert("Please select a rating");
        e.preventDefault();
        const element = $(this).find(".yayrev-review-rating")[0];
        const elementPosition =
          element.getBoundingClientRect().top + window.scrollY - 100;
        window.scrollTo({
          top: elementPosition,
          behavior: "smooth",
        });
        return false;
      }
    }

    // File upload validation
    var fileInput = $(this).find("#yayrev-file-input");
    if (
      fileInput.length &&
      fileInput.prop("required") &&
      fileInput[0].files.length === 0
    ) {
      e.preventDefault();
      alert(yayrev.texts.file_required_notice);
      return false;
    }

    // Review title validation max length 60
    var reviewTitle = $(this).find("#yayrev-title").val();
    if (reviewTitle && reviewTitle.length > 60) {
      e.preventDefault();
      alert(yayrev.texts.review_title_max_length_notice);
      return false;
    }

    // GDPR validation
    if (
      $(this).find("#yayrev-gdpr-checkbox").length &&
      !$(this).find("#yayrev-gdpr-checkbox").is(":checked")
    ) {
      e.preventDefault();
      alert(yayrev.texts.gdpr_notice);
      return false;
    }

    // Add nonce to form data
    var nonce = $(this).find("#yayrev_nonce").val();
    if (nonce) {
      $(this).append(
        '<input type="hidden" name="yayrev_nonce" value="' + nonce + '">'
      );
    }
  });

  $("#yayrev-file-input").on("change", async function (event) {
    const dropzone = document.querySelector(".yayrev-upload-button");
    const accept = dropzone.dataset.accept;

    var max_upload_files =
      yayrev.max_upload_files && yayrev.max_upload_files !== ""
        ? parseInt(yayrev.max_upload_files)
        : null;
    var max_upload_file_size = parseInt(yayrev.max_upload_file_size);

    var files = Array.from(event.target.files);

    // Show loading state
    const uploadCard = document.querySelector(".yayrev-upload-button");
    uploadCard.classList.add("loading");

    // Filter out invalid file types first
    files = files.filter((file) => {
      if (isValidFileType(file, accept)) {
        return true;
      } else {
        alert("File type not supported: " + file.name);
        return false;
      }
    });

    // Only proceed if there are valid files
    if (files.length > 0) {
      // Add new files to yayReviewsFilesArr
      for (const file of files) {
        if (
          !yayReviewsFilesArr.some(
            (f) => f.name === file.name && f.size === file.size
          )
        ) {
          // Check if file size is too large before adding to array
          if (file.size > max_upload_file_size * 1024) {
            alert(
              yayrev.texts.file_size_notice
                .replace("%1$s", file.name)
                .replace("%2$s", max_upload_file_size)
            );
            continue;
          }
          yayReviewsFilesArr.push(file);
        }
      }

      // Limit total files
      if (max_upload_files && yayReviewsFilesArr.length > max_upload_files) {
        alert(
          yayrev.texts.file_quantity_notice.replace("%1$s", max_upload_files)
        );
        yayReviewsFilesArr = yayReviewsFilesArr.slice(0, max_upload_files);
      }

      // Update the file input
      var dataTransfer = new DataTransfer();
      yayReviewsFilesArr.forEach(function (file) {
        dataTransfer.items.add(file);
      });
      fileInput.files = dataTransfer.files;

      await renderThumbnails();
    }

    uploadCard.classList.remove("loading");
  });

  // Create modal HTML if it doesn't exist
  function ensureModalExists() {
    if (!document.getElementById("yayrev-preview-media-modal")) {
      const modalHTML = `
        <div id="yayrev-preview-media-modal">
          <div class="yayrev-preview-media-modal-wrapper">
            <span id="yayrev-preview-media-modal-close">&times;</span>
            <div id="yayrev-preview-media-modal-content">
              <!-- Content will be inserted here -->
            </div>
          </div>
        </div>
      `;
      document.body.insertAdjacentHTML("beforeend", modalHTML);

      // Add modal close handler
      document
        .getElementById("yayrev-preview-media-modal-close")
        .addEventListener("click", () => {
          document
            .getElementById("yayrev-preview-media-modal")
            .classList.add("hidden");
        });

      // Close modal when clicking outside
      document
        .getElementById("yayrev-preview-media-modal")
        .addEventListener("click", (e) => {
          if (e.target.id === "yayrev-preview-media-modal") {
            e.target.classList.add("hidden");
          }
        });
    }
  }

  // Show media in modal
  function showMediaInModal(file, thumbnailUrl) {
    ensureModalExists();
    const modal = document.getElementById("yayrev-preview-media-modal");
    const modalContent = document.getElementById(
      "yayrev-preview-media-modal-content"
    );

    if (file.type.startsWith("video/")) {
      modalContent.innerHTML = `
        <video controls>
          <source src="${URL.createObjectURL(file)}" type="${file.type}">
          Your browser does not support the video tag.
        </video>
      `;
    } else {
      modalContent.innerHTML = `
        <img src="${thumbnailUrl}" alt="preview">
      `;
    }

    modal.classList.remove("hidden");
  }

  // Add click handler for thumbnails
  $(document).on("click", ".yayrev-upload-media__upload-item", function (e) {
    e.preventDefault();
    e.stopPropagation();
    const index = $(this).find("button").data("index");
    const file = yayReviewsFilesArr[index];
    const thumbnailUrl = $(this).find("img").attr("src");
    showMediaInModal(file, thumbnailUrl);
  });
});

jQuery(document).ready(function ($) {
  function updateArrowStates() {
    const track = $(".yayrev-all-media-track")[0];
    if (!track) return;

    const wrapper = $(".yayrev-all-media__list");
    const leftArrow = wrapper.find(".yayrev-nav-prev");
    const rightArrow = wrapper.find(".yayrev-nav-next");

    // A small tolerance to handle sub-pixel rendering issues
    const scrollEnd =
      Math.abs(track.scrollWidth - track.clientWidth - track.scrollLeft) < 1;
    const scrollStart = track.scrollLeft < 1;
    const isOverflowing = track.scrollWidth > track.clientWidth;

    if (!isOverflowing) {
      leftArrow.prop("disabled", true);
      rightArrow.prop("disabled", true);
    } else {
      leftArrow.prop("disabled", scrollStart);
      rightArrow.prop("disabled", scrollEnd);
    }
  }

  const slider = $(".yayrev-all-media");
  if (slider !== undefined) {
    const track = slider.find(".yayrev-all-media-track");
    // get all media reviews
    const mediaReviews = $(
      ".yayrev-review__media-list .yayrev-review__media-item img"
    );

    if (mediaReviews.length === 0) {
      slider.remove();
      return;
    }

    mediaReviews.each(function () {
      const img = $(this);
      const imageWrap = img.closest(".yayrev-review__media-item");
      const imageClone = imageWrap.clone();
      // Add to first position
      track.append(imageClone);
    });

    // Update on scroll
    track.on("scroll", updateArrowStates);
    // Update on resize
    $(window).on("resize", updateArrowStates);
  }

  function updateScrollable() {
    const track = $(".yayrev-all-media-track")[0];

    if (!track || !track.children.length) return;

    const style = window.getComputedStyle(track);
    const gap = parseFloat(style.gap) || 0;
    const cardWidth = track.children[0].offsetWidth;

    const totalCards = $(track).find(".yayrev-media-card").length;
    const maxCardsPerView = Math.floor(track.clientWidth / (cardWidth + gap));

    if (totalCards > maxCardsPerView) {
      $(track).closest(".yayrev-all-media__list").addClass("scrollable");
    } else {
      $(track).closest(".yayrev-all-media__list").removeClass("scrollable");
    }
  }

  updateScrollable();

  $(window).on("resize", function () {
    updateScrollable();
  });

  $(document).on("click", ".yayrev-all-media-arrow", function () {
    const track = $(".yayrev-all-media-track")[0];
    if (!track || !track.children.length) return;

    const style = window.getComputedStyle(track);
    const gap = parseFloat(style.gap) || 0;
    const cardWidth = track.children[0].offsetWidth;
    const scrollAmount = cardWidth + gap;

    if ($(this).hasClass("yayrev-nav-prev")) {
      track.scrollBy({ left: -scrollAmount, behavior: "smooth" });
    } else {
      track.scrollBy({ left: scrollAmount, behavior: "smooth" });
    }
  });
});

jQuery(document).ready(function ($) {
  /** Handle form rating */
  $(document).on(
    "click",
    ".yayrev-review-rating .yayrev-review-rating__star-item",
    function () {
      // Get rating value from data attribute (supports custom rating types)
      const ratingValue = $(this).data("rating-value");
      const position = $(this).index();
      const root = $(this).closest(".yayrev-review-rating");
      const stars = root.find(".yayrev-review-rating__star-item");
      const isRatingCustom = $(this).data("is-rating-custom");
      root.find("[name='rating']").val(ratingValue);
      stars.each((ind, el) => {
        const checkActive = +isRatingCustom ? ind === position : ind <= position
        if (checkActive) {
          $(el).addClass("active");
        } else {
          $(el).removeClass("active");
        }
      });
    }
  );

  $(".yayrev-reviews__form .yayrev-review-rating__stars").each((_, el) => {
    const stars = $(el).find(".yayrev-review-rating__star-item");
    const isRatingCustom = $(stars).data("is-rating-custom");
    if (!+isRatingCustom) {
      stars.each((pos, starEl) => {
        $(starEl).on("mouseover", function () {
          stars.each((ind, se) => {
            if ($(se).hasClass("active")) {
              return;
            }
            if (ind <= pos) {
              $(se).addClass("highlight");
            }
          });
        });
  
        $(starEl).on("mouseout", function () {
          stars.each((_, se) => {
            $(se).removeClass("highlight");
          });
        });
      });
    }

  });

  $(document).on("click", "#commentform button[type='submit']", function (e) {
    const form = $(this).closest("#commentform");
    
    const commentParent = form.find("[name='comment_parent']").val();
    const isReply = commentParent && commentParent !== "0";

    if (!isReply) {
      const rating = form.find("[name='rating']").val();
      if (!rating) {
        alert("Please select a rating");
        e.preventDefault();
        const element = document.querySelector(".yayrev-review-rating");
        const elementPosition =
          element.getBoundingClientRect().top + window.scrollY - 100;
        window.scrollTo({
          top: elementPosition,
          behavior: "smooth",
        });
        return false;
      }
    }
  });

  $(document).on("click", ".yayrev-write-review-button", function () {
    if ($('.yayrev-reviews').data('layout') === 'layout_2') {
      $('.yayrev-portal.yayrev-review-form-portal').show();
    }
  });

  $(document).on("click", ".yayrev-form-buttons .yayrev-cancel-button", function () {
    if ($('.yayrev-reviews').data('layout') === 'layout_2') {
      $('.yayrev-portal.yayrev-review-form-portal').hide();
    }
  });


  // Note: Reply form logic has been moved to reply-form.js for better code organization
});
