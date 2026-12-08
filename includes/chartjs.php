<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<?php
$chartCdnHost = !empty($this->options->jsdelivrLink) ? $this->options->jsdelivrLink : 'cdn.jsdelivr.net';
$chartScriptUrl = 'https://' . $chartCdnHost . '/npm/chart.js@4/dist/chart.umd.min.js';
?>
<style>
  .chartjs-wrap {
    position: relative;
    margin: 1.2em auto;
    max-width: 100%;
    padding: 0.5em;
  }
  .chartjs-wrap canvas {
    max-width: 100%;
  }
</style>
<script>
  (() => {
    const CHART_URL = <?php echo json_encode($chartScriptUrl, JSON_UNESCAPED_SLASHES); ?>;
    let chartLoader = null;

    const loadChartJs = () => {
      if (window.Chart) return Promise.resolve(window.Chart);
      if (chartLoader) return chartLoader;
      chartLoader = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = CHART_URL;
        script.async = true;
        script.onload = () => resolve(window.Chart);
        script.onerror = (err) => {
          chartLoader = null;
          reject(err);
        };
        document.head.appendChild(script);
      });
      return chartLoader;
    };

    const collectChartNodes = () => {
      const highlightBlocks = document.querySelectorAll(
        '#article-container figure.highlight.chart, #article-container figure.highlight.chartjs'
      );
      highlightBlocks.forEach((figure) => {
        const lines = figure.querySelectorAll('td.code .line');
        let code = '';
        if (lines.length) {
          code = Array.from(lines).map((el) => el.textContent).join('\n');
        } else {
          const codeEl = figure.querySelector('td.code pre') || figure.querySelector('pre');
          code = codeEl ? codeEl.textContent : '';
        }
        const wrap = document.createElement('div');
        wrap.className = 'chartjs-wrap';
        wrap.dataset.chartCode = code.trim();
        figure.replaceWith(wrap);
      });

      const codeBlocks = document.querySelectorAll(
        '#article-container pre > code.lang-chart, #article-container pre > code.language-chart, #article-container pre > code.lang-chartjs, #article-container pre > code.language-chartjs'
      );
      codeBlocks.forEach((code) => {
        const pre = code.parentElement;
        if (!pre) return;
        const container = pre.closest('figure.highlight') || pre;
        const wrap = document.createElement('div');
        wrap.className = 'chartjs-wrap';
        wrap.dataset.chartCode = (code.textContent || '').trim();
        container.replaceWith(wrap);
      });

      return document.querySelectorAll('#article-container .chartjs-wrap[data-chart-code]');
    };

    const renderCharts = async () => {
      const nodes = collectChartNodes();
      if (!nodes.length) return;
      try {
        const Chart = await loadChartJs();
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        Chart.defaults.color = isDark ? 'rgba(255, 255, 255, 0.8)' : 'rgba(0, 0, 0, 0.8)';
        Chart.defaults.borderColor = isDark ? 'rgba(255, 255, 255, 0.12)' : 'rgba(0, 0, 0, 0.1)';

        nodes.forEach((node) => {
          if (node.__chartInstance) {
            node.__chartInstance.destroy();
            node.__chartInstance = null;
          }
          try {
            const config = JSON.parse(node.dataset.chartCode);
            node.innerHTML = '';
            const canvas = document.createElement('canvas');
            node.appendChild(canvas);
            node.__chartInstance = new Chart(canvas.getContext('2d'), config);
          } catch (e) {
            node.textContent = node.dataset.chartCode;
          }
        });
      } catch (err) {
        console.error('[Typecho-Butterfly] Failed to load Chart.js:', err);
      }
    };

    const initObserver = () => {
      if (window.__butterflyChartObserver) return;
      const observer = new MutationObserver((mutations) => {
        for (const m of mutations) {
          if (m.attributeName === 'data-theme') {
            renderCharts();
            break;
          }
        }
      });
      observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
      window.__butterflyChartObserver = observer;
    };

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', () => {
        initObserver();
        renderCharts();
      });
    } else {
      initObserver();
      renderCharts();
    }

    document.addEventListener('pjax:complete', renderCharts);
  })();
</script>
