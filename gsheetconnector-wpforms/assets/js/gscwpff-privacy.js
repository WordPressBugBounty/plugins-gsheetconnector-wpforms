jQuery(function ($) {
  "use strict";

  var cfg = window.gscwpffPrivacy || {};
  var ajaxUrl = cfg.ajax_url || window.ajaxurl;
  var i18n = cfg.i18n || {};

  /**
   * Wires up one notice block (editor, live preview, enable toggle) so the
   * Privacy Policy and GDPR notices behave identically.
   *
   * The live preview target is the notice markup rendered below the form inside
   * the "Form Preview" (identified by cssClass). That markup is swapped wholesale
   * when the previewed form changes, so the node is looked up fresh on every edit
   * (and created on the fly if the notice was not rendered yet).
   */
  function initNoticeBlock(prefix, editorId, cssClass) {
    var $editorTextarea = $("#" + editorId);
    var $enable = $("#" + prefix + "_enable");
    if (!$editorTextarea.length) {
      return null;
    }

    function getPreviewNode() {
      if (!cssClass) {
        return $();
      }
      var $wrap = $("#gscwpff_form_preview");
      var $node = $wrap.find("." + cssClass);
      if (!$node.length && $wrap.length) {
        $node = $('<div class="' + cssClass + '"></div>').appendTo($wrap);
      }
      return $node;
    }

    // The Visual editor is TinyMCE; without it the textarea is edited directly.
    function getContent() {
      if (typeof tinymce !== "undefined") {
        var ed = tinymce.get(editorId);
        if (ed && !ed.isHidden()) {
          var content = ed.getContent();
          // An editor that initialised inside a hidden section reports '': keep
          // the textarea's text then, so saving does not wipe the stored notice.
          if (content || $editorTextarea.closest(".d-none").length === 0) {
            return content;
          }
        }
      }
      return $editorTextarea.val();
    }

    function applyText() {
      getPreviewNode().html(getContent());
    }

    function applyEnabled() {
      var isOn = $enable.is(":checked");
      var $node = getPreviewNode();
      // Notice was saved as disabled, so the server did not render it: fill it from the editor.
      if (isOn && $node.length && !$.trim($node.text())) {
        $node.html(getContent());
      }
      $node.toggle(isOn);
    }

    $editorTextarea.on("input", applyText);
    $(document).on("tinymce-editor-init", function (e, editor) {
      if (editor.id === editorId) {
        editor.on("input change keyup SetContent Undo Redo", applyText);
      }
    });

    $enable.on("change", applyEnabled);

    applyEnabled();

    return {
      enable: $enable,
      // Only visibility is re-synced after a preview reload: the server-rendered
      // text is already correct, and a TinyMCE editor that has just been
      // (re)initialised often returns an empty string.
      applyAll: applyEnabled,
      getContent: getContent,
    };
  }

  function syncSectionVisibility() {
    $(".gscwpff-gdpr-section").toggleClass("d-none", !$("#gscwpff_gdpr_enable").is(":checked"));
    $(".gscwpff-privacy-section").toggleClass("d-none", !$("#gscwpff_privacy_enable").is(":checked"));
    $(".gscwpff-branding-section").toggleClass("d-none", !$("#gscwpff_branding_enable").is(":checked"));
  }

  // A TinyMCE editor that initialises while its container is display:none never
  // renders its iframe correctly (getContent() keeps returning ''). Re-create the
  // editor once its section becomes visible.
  function refreshHiddenEditor(editorId) {
    if (typeof tinymce === "undefined") {
      return;
    }
    var editor = tinymce.get(editorId);
    if (!editor || !editor.initialized) {
      return;
    }
    tinymce.execCommand("mceRemoveEditor", false, editorId);
    tinymce.execCommand("mceAddEditor", false, editorId);
  }

  $("#gscwpff_gdpr_enable").on("change", function () {
    syncSectionVisibility();
    if ($(this).is(":checked")) {
      refreshHiddenEditor("gscwpffgdprtext");
    }
  });

  $("#gscwpff_privacy_enable").on("change", function () {
    syncSectionVisibility();
    if ($(this).is(":checked")) {
      refreshHiddenEditor("gscwpffprivacytext");
    }
  });

  $("#gscwpff_branding_enable").on("change", syncSectionVisibility);

  syncSectionVisibility();

  // The Privacy Policy notice is intentionally not live-previewed: on the real
  // front end it only appears on the designated Privacy Policy page.
  var privacyBlock = initNoticeBlock("gscwpff_privacy", "gscwpffprivacytext");
  var gdprBlock = initNoticeBlock(
    "gscwpff_gdpr",
    "gscwpffgdprtext",
    "gscwpff-frontend-gdpr-notice",
  );

  var msgTimer = null;

  function showMessage($msg, text, ok) {
    clearTimeout(msgTimer);
    $msg
      .text(text)
      .toggleClass("gsc-success", ok)
      .removeClass("d-none");
    msgTimer = setTimeout(function () {
      $msg.addClass("d-none");
    }, 3000);
  }

  $("#gscwpff_privacy_save").on("click", function () {
    var $btn = $(this);
    var $loader = $(".gscwpff_privacy_loader");
    var $msg = $("#gscwpff-privacy-popup");

    $loader.addClass("loading");
    $btn.prop("disabled", true);

    var data = {
      action: "gscwpff_save_privacy_setting",
      nonce: $("#gscwpff-privacy-setting-ajax-nonce").val(),
      gscwpff_branding_enable: $("#gscwpff_branding_enable").is(":checked") ? 1 : 0,
      gscwpff_branding_display:
        $('input[name="gscwpff_branding_display"]:checked').val() || "visible",
      gscwpff_branding_nofollow: $('input[name="gscwpff_branding_nofollow"]').is(":checked") ? 1 : 0,
    };

    if (privacyBlock) {
      data.gscwpff_privacy_enable = privacyBlock.enable.is(":checked") ? 1 : 0;
      data.gscwpff_privacy_text = privacyBlock.getContent();
    }

    if (gdprBlock) {
      data.gscwpff_gdpr_enable = gdprBlock.enable.is(":checked") ? 1 : 0;
      data.gscwpff_gdpr_text = gdprBlock.getContent();
    }

    $.ajax({
      url: ajaxUrl,
      type: "POST",
      dataType: "json",
      data: data,
    })
      .done(function (response) {
        if (response && response.success) {
          showMessage($msg, (response.data && response.data.message) || i18n.saved, true);
        } else {
          showMessage($msg, (response && response.data && response.data.message) || i18n.error, false);
        }
      })
      .fail(function () {
        showMessage($msg, i18n.error, false);
      })
      .always(function () {
        $loader.removeClass("loading");
        $btn.prop("disabled", false);
      });
  });

  var previewXhr = null;

  // The previewed form is display only: pressing Enter in a field must not submit it.
  $("#gscwpff_form_preview").on("submit", "form", function (e) {
    e.preventDefault();
  });

  $("#gscwpff_preview_form").on("change", function () {
    var formId = $(this).val();
    var $preview = $("#gscwpff_form_preview");

    if (previewXhr) {
      previewXhr.abort();
      previewXhr = null;
    }

    if (!formId) {
      $preview.empty();
      return;
    }

    $preview.addClass("gscwpff-preview-loading").empty();

    previewXhr = $.ajax({
      url: ajaxUrl,
      type: "POST",
      dataType: "json",
      data: {
        action: "gscwpff_preview_form",
        form_id: formId,
        nonce: $("#gscwpff-privacy-setting-ajax-nonce").val(),
      },
      success: function (response) {
        // Stop the loader first, so nothing below can leave it spinning.
        $preview.removeClass("gscwpff-preview-loading");

        if (response && response.success && response.data && response.data.html) {
          $preview.html(response.data.html);
        } else {
          $preview.text(
            (response && response.data && response.data.message) || i18n.preview_error,
          );
        }

        // Re-apply the current toggle / editor state to the freshly rendered notice.
        try {
          if (gdprBlock) {
            gdprBlock.applyAll();
          }
        } catch (e) {
          if (window.console) {
            console.error("GSheetConnector preview:", e);
          }
        }
      },
      error: function (xhr, status) {
        if (status === "abort") {
          return; // ignore our own aborts
        }
        $preview.removeClass("gscwpff-preview-loading").text(i18n.preview_error);
      },
      complete: function () {
        $preview.removeClass("gscwpff-preview-loading");
        previewXhr = null;
      },
    });
  });

  // Load the first form's preview on page load.
  $("#gscwpff_preview_form").trigger("change");
});
