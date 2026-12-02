/**
 * "Entries Dashboard" on the plugin's Dashboard tab: draws both charts and reloads
 * the numbers when another form is picked.
 *
 * Chart.js is enqueued ahead of this file. The first data set is in the section's "data-stats" attribute.
 */
(function () {
  "use strict";

  var root = document.getElementById("gscwpff-entries-dashboard");
  if (!root) {
    return;
  }

  var initial;
  try {
    initial = JSON.parse(root.getAttribute("data-stats"));
  } catch (e) {
    return;
  }

  var i18n = initial.i18n;
  var lineColor = "#f97316";
  var lineFill = "#ffedd5";
  var lineChart = null;
  var pieChart = null;

  // Total in the middle of the doughnut, and a grey ring when there is nothing to show.
  var centerText = {
    id: "gscwpffCenterText",
    afterDraw: function (chart) {
      var arc = chart.getDatasetMeta(0).data[0];
      if (!arc) {
        return;
      }

      var values = chart.data.datasets[0].data;
      var total = values[0] + values[1];
      var ctx = chart.ctx;
      ctx.save();

      if (!total) {
        ctx.beginPath();
        ctx.arc(arc.x, arc.y, (arc.innerRadius + arc.outerRadius) / 2, 0, 2 * Math.PI);
        ctx.lineWidth = arc.outerRadius - arc.innerRadius;
        ctx.strokeStyle = "#f1f5f9";
        ctx.stroke();
      }

      ctx.textAlign = "center";
      ctx.textBaseline = "middle";
      ctx.font = "700 26px sans-serif";
      ctx.fillStyle = "#111827";
      ctx.fillText(total.toLocaleString(), arc.x, arc.y - 10);
      ctx.font = "400 12px sans-serif";
      ctx.fillStyle = "#6b7280";
      ctx.fillText(i18n.total, arc.x, arc.y + 14);
      ctx.restore();
    },
  };

  // Counts in the legend, so the values can be read without hovering.
  function statusLabels(data) {
    return [
      i18n.read + " (" + data.read.toLocaleString() + ")",
      i18n.unread + " (" + data.unread.toLocaleString() + ")",
    ];
  }

  function createLineChart(canvas, data) {
    return new Chart(canvas, {
      type: "line",
      data: {
        labels: data.labels,
        datasets: [
          {
            label: i18n.entries,
            data: data.values,
            borderColor: lineColor,
            backgroundColor: lineFill, // also the centre of each point
            borderWidth: 2,
            fill: true,
            // Smooth, but never dips below zero between two points.
            cubicInterpolationMode: "monotone",
            pointRadius: 2,
            pointHoverRadius: 5,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false, // height comes from the wrapper
        interaction: { mode: "index", intersect: false },
        plugins: { legend: { display: false } },
        scales: {
          x: { offset: true },
          y: { beginAtZero: true, ticks: { precision: 0 } },
        },
      },
    });
  }

  function createPieChart(canvas, data) {
    return new Chart(canvas, {
      type: "doughnut",
      data: {
        labels: statusLabels(data),
        datasets: [
          {
            data: [data.read, data.unread],
            backgroundColor: ["#10b981", "#f59e0b"],
            borderWidth: 0,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: "bottom" },
          tooltip: {
            callbacks: {
              // The label already holds the count.
              label: function (item) {
                return " " + item.label;
              },
              title: function () {
                return "";
              },
            },
          },
        },
      },
      plugins: [centerText],
    });
  }

  function drawCharts(data) {
    var lineCanvas = document.getElementById("gscwpff-entries-chart");
    var pieCanvas = document.getElementById("gscwpff-status-chart");
    if (typeof Chart === "undefined" || !lineCanvas || !pieCanvas) {
      return;
    }

    if (!lineChart) {
      lineChart = createLineChart(lineCanvas, data);
      pieChart = createPieChart(pieCanvas, data);
      return;
    }

    lineChart.data.labels = data.labels;
    lineChart.data.datasets[0].data = data.values;
    lineChart.update();

    pieChart.data.labels = statusLabels(data);
    pieChart.data.datasets[0].data = [data.read, data.unread];
    pieChart.update();
  }

  function showStats(data) {
    ["total", "unread", "read", "new_today"].forEach(function (key) {
      var el = document.getElementById("gscwpff-stat-" + key);
      if (el) {
        el.textContent = data[key].toLocaleString();
      }
    });
  }

  // Point the Total / Unread cards at the entries of the selected form.
  function showLinks(option) {
    var total = document.getElementById("gscwpff-link-total");
    var unread = document.getElementById("gscwpff-link-unread");
    if (total && unread) {
      total.href = option.getAttribute("data-total-url");
      unread.href = option.getAttribute("data-unread-url");
    }
  }

  function initFormFilter() {
    var select = document.getElementById("gscwpff-form-filter");
    var loader = document.getElementById("gscwpff-loader");
    if (!select || !loader) {
      return;
    }

    var shownValue = select.value; // form whose numbers are on screen
    var requestSeq = 0; // a slow, older response must not overwrite a newer one

    select.addEventListener("change", function () {
      var seq = ++requestSeq;
      var option = select.options[select.selectedIndex];

      var body = new FormData();
      body.append("action", "gscwpff_dashboard_stats");
      body.append("security", root.getAttribute("data-nonce"));
      body.append("form_id", option.value);

      loader.classList.remove("d-none");

      fetch(window.ajaxurl, { method: "POST", body: body, credentials: "same-origin" })
        .then(function (response) {
          return response.json();
        })
        .then(function (json) {
          if (seq !== requestSeq) {
            return;
          }
          if (!json || !json.success) {
            throw new Error("Request failed");
          }
          shownValue = option.value;
          showStats(json.data);
          showLinks(option);
          drawCharts(json.data);
          loader.classList.add("d-none");
        })
        .catch(function () {
          if (seq === requestSeq) {
            select.value = shownValue; // keep the dropdown in line with the numbers
            loader.classList.add("d-none");
          }
        });
    });
  }

  drawCharts(initial);
  initFormFilter();
})();
