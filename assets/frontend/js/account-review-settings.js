(function ($) {
  $(document).ready(function () {
    $("#use-custom-avatar").on("change", function () {
      if ($(this).is(":checked")) {
        $(".yayrev-select-avatar-wrapper").removeClass("hidden");
        $("#avatar").prop("disabled", false);
      } else {
        $(".yayrev-select-avatar-wrapper").addClass("hidden");
        $("#avatar").prop("disabled", true);
      }
    });

    $("#avatar").on("change", function () {
      const imageUrl = URL.createObjectURL(this.files[0]);
      $(".yayrev-select-avatar-wrapper img").attr("src", imageUrl);
    });
  });
})(window.jQuery);
