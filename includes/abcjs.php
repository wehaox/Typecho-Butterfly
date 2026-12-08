<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<?php
$abcCdnHost = !empty($this->options->jsdelivrLink) ? $this->options->jsdelivrLink : 'cdn.jsdelivr.net';
$abcScriptUrl = 'https://' . $abcCdnHost . '/npm/abcjs@6/dist/abcjs-basic-min.js';
?>
<style>
  .abcjs-wrap {
    margin: 1.2em 0;
    padding: 0.8em;
    overflow-x: auto;
    border-radius: 8px;
  }
  .abcjs-wrap svg {
    max-width: 100%;
    height: auto;
  }
  [data-theme="dark"] .abcjs-wrap {
    color: rgba(255, 255, 255, 0.85);
  }
</style>
<script>
  (() => {
    const ABCJS_URL = <?php echo json_encode($abcScriptUrl, JSON_UNESCAPED_SLASHES); ?>;
    let abcLoader = null;

    const loadAbcjs = () => {
      if (window.ABCJS) return Promise.resolve(window.ABCJS);
      if (abcLoader) return abcLoader;
      abcLoader = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = ABCJS_URL;
        script.async = true;
        script.onload = () => resolve(window.ABCJS);
        script.onerror = (err) => {
          abcLoader = null;
          reject(err);
        };
        document.head.appendChild(script);
      });
      return abcLoader;
    };

    const collectAbcNodes = () => {
      const highlightBlocks = document.querySelectorAll(
        '#article-container figure.highlight.abc, #article-container figure.highlight.abcjs'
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
        wrap.className = 'abcjs-wrap';
        wrap.dataset.abcCode = code.trim();
        figure.replaceWith(wrap);
      });

      const codeBlocks = document.querySelectorAll(
        '#article-container pre > code.lang-abc, #article-container pre > code.language-abc, #article-container pre > code.lang-abcjs, #article-container pre > code.language-abcjs'
      );
      codeBlocks.forEach((code) => {
        const pre = code.parentElement;
        if (!pre) return;
        const container = pre.closest('figure.highlight') || pre;
        const wrap = document.createElement('div');
        wrap.className = 'abcjs-wrap';
        wrap.dataset.abcCode = (code.textContent || '').trim();
        container.replaceWith(wrap);
      });

      return document.querySelectorAll('#article-container .abcjs-wrap[data-abc-code]');
    };

    const renderAbc = async () => {
      const nodes = collectAbcNodes();
      if (!nodes.length) return;
      try {
        const ABCJS = await loadAbcjs();
        nodes.forEach((node) => {
          if (node.dataset.abcRendered === 'true') return;
          ABCJS.renderAbc(node, node.dataset.abcCode, { responsive: 'resize' });
          node.dataset.abcRendered = 'true';
        });
      } catch (err) {
        console.error('[Typecho-Butterfly] Failed to load ABCJS:', err);
      }
    };

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', renderAbc);
    } else {
      renderAbc();
    }

    document.addEventListener('pjax:complete', renderAbc);
  })();
</script>
