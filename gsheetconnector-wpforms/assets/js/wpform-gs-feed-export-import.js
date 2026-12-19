/* global wpforms_builder, wpgsFeedTransfer, WPFormsBuilder */
/**
 * Export / Import buttons of the feed settings in the form builder.
 *
 * @since 4.0.6
 */
(function ($) {
  "use strict";

  var strings = window.wpgsFeedTransfer || {};

  function getFormId() {
    return $("#wpforms-builder-form").data("id");
  }

  function isFormSaved() {
    return (
      "undefined" === typeof WPFormsBuilder ||
      !WPFormsBuilder.formIsSaved ||
      WPFormsBuilder.formIsSaved()
    );
  }

  // Banner like the plugin's other success and error messages.
  function setMessage($message, text, type) {
    $message
      .removeClass("is-success is-error")
      .addClass("is-" + type)
      .text(text);
  }

  function showMessage(title, text) {
    var $message = $('<p class="gscwpff-popup-msg"></p>');

    setMessage($message, text, "error");

    $.alert({
      title: title,
      content: $message.prop("outerHTML"),
      icon: "fa fa-exclamation-circle",
      type: "orange",
      buttons: {
        confirm: { text: strings.ok, btnClass: "gsc-import-confirm-btn", keys: ["enter"] },
      },
    });
  }

  function getError(response) {
    var data =
      response &&
      (response.responseJSON ? response.responseJSON.data : response.data);

    return "string" === typeof data ? data : strings.error;
  }

  function download(fileName, content) {
    var url = window.URL.createObjectURL(
        new window.Blob([content], { type: "application/json" }),
      ),
      link = document.createElement("a");

    link.href = url;
    link.download = fileName;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    window.URL.revokeObjectURL(url);
  }

  function exportFeed(feedId) {
    return $.post(wpforms_builder.ajax_url, {
      action: "gscwpff_export_feed",
      security: strings.nonce,
      form_id: getFormId(),
      feed_id: feedId,
    })
      .done(function (response) {
        if (response && response.success) {
          download(response.data.file_name, response.data.content);
        } else {
          showMessage(strings.exportTitle, getError(response));
        }
      })
      .fail(function (xhr) {
        showMessage(strings.exportTitle, getError(xhr));
      });
  }

  function openImportDialog() {
    var $content = $(
      "<div><p></p>" +
        '<p class="gscwpff-import-warning"></p>' +
        '<label class="gscwpff-upload">' +
        '<input type="file" class="gscwpff-upload__file" accept=".json,application/json">' +
        '<svg class="gscwpff-json__icon" viewBox="0 0 24 24" fill="none" width="22" height="22" aria-hidden="true">' +
        '<path d="M6 2H14L19 7V20C19 21.1046 18.1046 22 17 22H6C4.89543 22 4 21.1046 4 20V4C4 2.89543 4.89543 2 6 2Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"></path>' +
        '<path d="M14 2V7H19" stroke="currentColor" stroke-width="2" stroke-linejoin="round"></path>' +
        '<path d="M9 12C7.5 12 7.5 13 7.5 14C7.5 15 7.5 16 9 16" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"></path>' +
        '<path d="M15 12C16.5 12 16.5 13 16.5 14C16.5 15 16.5 16 15 16" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"></path>' +
        "</svg>" +
        '<span class="gscwpff-upload__text"><strong></strong><span class="gscwpff-upload__name"></span></span>' +
        "</label>" +
        '<p class="gscwpff-popup-msg" role="alert"></p></div>',
    );

    $content.find("p").first().text(strings.importHelp);
    $content.find(".gscwpff-import-warning").text(strings.importWarning);
    $content.find("strong").text(strings.uploadLabel);
    $content
      .find(".gscwpff-upload__name")
      .text(strings.uploadHint)
      .attr("data-hint", strings.uploadHint);

    $.confirm({
      title: strings.importTitle,
      content: $content.html(),
      icon: "fa fa-download",
      type: "blue",
      onContentReady: function () {
        // The popup builds its own buttons, so the loader is placed before Import here.
        this.$btnc.prepend('<div class="gscwpf-import-loader"></div>');
      },
      buttons: {
        confirm: {
          text: strings.import,
          btnClass: "gsc-import-confirm-btn",
          action: function () {
            var dialog = this,
              file = dialog.$content.find('input[type="file"]')[0].files[0],
              $message = dialog.$content.find('[role="alert"]'),
              $loader = dialog.$btnc.find(".gscwpf-import-loader"),
              data;

            $message.text("");

            if (!file) {
              setMessage($message, strings.chooseFile, "error");
              return false;
            }

            data = new window.FormData();
            data.append("action", "gscwpff_import_feed");
            data.append("security", strings.nonce);
            data.append("form_id", getFormId());
            data.append("feed_file", file);

            dialog.buttons.confirm.disable();
            dialog.buttons.cancel.disable();
            $loader.addClass("loading");

            function failed(response) {
              $loader.removeClass("loading");
              setMessage($message, getError(response), "error");
              dialog.buttons.confirm.enable();
              dialog.buttons.cancel.enable();
            }

            $.ajax({
              type: "POST",
              url: wpforms_builder.ajax_url,
              data: data,
              processData: false,
              contentType: false,
            })
              .done(function (response) {
                if (!response || !response.success) {
                  failed(response);
                  return;
                }

                $loader.removeClass("loading");
                setMessage($message, response.data.message, "success");

                // Leave the message readable before the builder reloads.
                window.setTimeout(function () {
                  window.location.href = response.data.redirect;
                }, 2000);
              })
              .fail(failed);

            return false;
          },
        },
        cancel: { text: strings.cancel },
      },
    });
  }

  $(document)
    .on("change", ".gscwpff-upload__file", function () {
      var $upload = $(this).closest(".gscwpff-upload"),
        $name = $upload.find(".gscwpff-upload__name");

      // Show the chosen file in place of the hint, and drop an earlier error.
      $name.text(
        this.files.length ? this.files[0].name : $name.attr("data-hint"),
      );
      $upload.siblings('[role="alert"]').text("");
    })
  .on("click", ".gscwpff-export-feed", function (e) {
    e.preventDefault();

    var $button = $(this);

    if ($button.prop("disabled")) {
        return;
    }

    var feedId = $button
        .closest(".wpforms-builder-settings-block")
        .attr("data-block-id");

    function restoreExportButton() {
        $button
            .html('<i class="fa fa-upload"></i>')
            .prop("disabled", false);
    }

    function startExport() {
        $button
            .html('<div class="gsc-export-loader loading"></div>')
            .prop("disabled", true);

        var exportRequest = exportFeed(feedId);

        // Handle AJAX requests.
        if (exportRequest && typeof exportRequest.always === "function") {
            exportRequest.always(function () {
                restoreExportButton();
            });
        } else {
            // Handle direct file downloads.
            setTimeout(function () {
                restoreExportButton();
            }, 1000);
        }
    }

    if (isFormSaved()) {
        startExport();
        return;
    }

    $.confirm({
        title: strings.exportTitle,
        content: $("<p></p>").text(strings.exportUnsaved).prop("outerHTML"),
        icon: "fa fa-exclamation-circle",
        type: "orange",
        buttons: {
            confirm: {
                text: strings.exportSaved,
                btnClass: "gsc-import-confirm-btn",
                action: function () {
                    startExport();
                },
            },
            cancel: {
                text: strings.cancel
            },
        },
    });
})
    .on("click", ".gscwpff-import-feed", function (e) {
      e.preventDefault();

      // The builder reloads after an import, which would drop unsaved changes.
      if (!isFormSaved()) {
        showMessage(strings.importTitle, strings.saveFirst);
        return;
      }

      openImportDialog();
    });
})(jQuery);
