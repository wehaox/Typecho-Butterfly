<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<?php
$mermaidLightTheme = !empty($this->options->MermaidLightTheme) ? $this->options->MermaidLightTheme : 'default';
$mermaidDarkTheme = !empty($this->options->MermaidDarkTheme) ? $this->options->MermaidDarkTheme : 'dark';
$mermaidOpenInNewTab = ($this->options->MermaidOpenInNewTab !== 'off');
$mermaidZoomPan = ($this->options->MermaidZoomPan !== 'off');
$mermaidCdnHost = !empty($this->options->jsdelivrLink) ? $this->options->jsdelivrLink : 'cdn.jsdelivr.net';
$mermaidScriptUrl = 'https://' . $mermaidCdnHost . '/npm/mermaid@11/dist/mermaid.min.js';
?>
<style>
  .mermaid-wrap {
    position: relative;
    margin: 1.2em 0;
    padding: 0.8em;
    overflow: hidden;
    text-align: center;
    border-radius: 8px;
  }
  .mermaid-wrap svg {
    max-width: 100%;
    height: auto;
    user-select: none;
  }
  .mermaid-wrap.mermaid-zoomable {
    cursor: grab;
  }
  .mermaid-wrap.mermaid-zoomable.is-dragging {
    cursor: grabbing;
  }
  .mermaid-open-btn {
    position: absolute;
    top: 8px;
    right: 8px;
    z-index: 2;
    width: 30px;
    height: 30px;
    padding: 0;
    border: none;
    border-radius: 6px;
    background: rgba(128, 128, 128, 0.18);
    color: var(--font-color, #4c4948);
    cursor: pointer;
    opacity: 0;
    transition: opacity 0.2s ease, background 0.2s ease;
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }
  .mermaid-wrap:hover .mermaid-open-btn,
  .mermaid-open-btn:focus {
    opacity: 1;
  }
  .mermaid-open-btn:hover {
    background: var(--btn-bg, #49b1f5);
    color: #fff;
  }
</style>
<script>
  (() => {
    const MERMAID_URL = <?php echo json_encode($mermaidScriptUrl, JSON_UNESCAPED_SLASHES); ?>;
    const THEME_LIGHT = <?php echo json_encode($mermaidLightTheme); ?>;
    const THEME_DARK = <?php echo json_encode($mermaidDarkTheme); ?>;
    const ENABLE_OPEN_NEW_TAB = <?php echo $mermaidOpenInNewTab ? 'true' : 'false'; ?>;
    const ENABLE_ZOOM_PAN = <?php echo $mermaidZoomPan ? 'true' : 'false'; ?>;
    let mermaidLoader = null;
    let renderSeq = 0;

    const getMermaidTheme = () =>
      document.documentElement.getAttribute('data-theme') === 'dark' ? THEME_DARK : THEME_LIGHT;

    const parseViewBox = (vb) => {
      if (!vb) return null;
      const parts = vb.trim().split(/[\s,]+/).map(Number);
      return parts.length === 4 && !parts.some(Number.isNaN) ? parts : null;
    };

    const getSvgViewBox = (svg) => {
      const attr = parseViewBox(svg.getAttribute('viewBox'));
      if (attr) return attr;
      try {
        const bbox = svg.getBBox();
        if (bbox && bbox.width && bbox.height) return [bbox.x, bbox.y, bbox.width, bbox.height];
      } catch (e) {}
      const w = Number(svg.getAttribute('width')) || 100;
      const h = Number(svg.getAttribute('height')) || 100;
      return [0, 0, w, h];
    };

    const setSvgViewBox = (svg, vb) => {
      svg.setAttribute('viewBox', vb.join(' '));
    };

    const openSvgInNewTab = (svg, initViewBox) => {
      const clone = svg.cloneNode(true);
      if (initViewBox && initViewBox.length === 4) {
        clone.setAttribute('viewBox', initViewBox.join(' '));
      }
      if (!clone.getAttribute('xmlns')) clone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
      const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
      const bg = getComputedStyle(document.body).backgroundColor || (isDark ? '#1e1e1e' : '#ffffff');
      const svgSource = new XMLSerializer().serializeToString(clone);
      const htmlSource = `<!doctype html><html><head><meta charset="utf-8" />
        <style>
          html, body { width: 100%; height: 100%; margin: 0; display: flex; align-items: center; justify-content: center; background: ${bg}; }
          svg { max-width: 100%; max-height: 100%; height: auto; width: auto; }
        </style>
        </head><body>${svgSource}<\/body><\/html>`;
      const blob = new Blob([htmlSource], { type: 'text/html;charset=utf-8' });
      const url = URL.createObjectURL(blob);
      window.open(url, '_blank', 'noopener');
      setTimeout(() => URL.revokeObjectURL(url), 5000);
    };

    const attachViewerButton = (wrap, svg, initViewBox) => {
      if (!ENABLE_OPEN_NEW_TAB) return;
      let btn = wrap.querySelector('.mermaid-open-btn');
      if (!btn) {
        btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'mermaid-open-btn';
        btn.title = '在新标签页打开大图';
        btn.innerHTML = '<i class="fas fa-search fa-fw" aria-hidden="true"></i>';
        wrap.appendChild(btn);
      }
      btn.onclick = (e) => {
        e.preventDefault();
        e.stopPropagation();
        openSvgInNewTab(svg, initViewBox);
      };
    };

    const attachZoomPan = (wrap, svg, initViewBox) => {
      if (!ENABLE_ZOOM_PAN) return;
      wrap.classList.add('mermaid-zoomable');
      let vb = [...initViewBox];
      let isDragging = false;
      let startX = 0;
      let startY = 0;
      let startVb = [...vb];

      svg.addEventListener('wheel', (e) => {
        e.preventDefault();
        const rect = svg.getBoundingClientRect();
        if (!rect.width || !rect.height) return;
        const factor = e.deltaY > 0 ? 1.12 : 0.89;
        const newW = Math.min(initViewBox[2] * 4, Math.max(initViewBox[2] * 0.2, vb[2] * factor));
        const newH = (newW / vb[2]) * vb[3];
        const ratioX = (e.clientX - rect.left) / rect.width;
        const ratioY = (e.clientY - rect.top) / rect.height;
        vb = [
          vb[0] + (vb[2] - newW) * ratioX,
          vb[1] + (vb[3] - newH) * ratioY,
          newW,
          newH
        ];
        setSvgViewBox(svg, vb);
      }, { passive: false });

      svg.addEventListener('pointerdown', (e) => {
        if (e.button !== 0) return;
        isDragging = true;
        startX = e.clientX;
        startY = e.clientY;
        startVb = [...vb];
        wrap.classList.add('is-dragging');
        svg.setPointerCapture(e.pointerId);
      });

      svg.addEventListener('pointermove', (e) => {
        if (!isDragging) return;
        const rect = svg.getBoundingClientRect();
        if (!rect.width || !rect.height) return;
        const dx = ((e.clientX - startX) / rect.width) * startVb[2];
        const dy = ((e.clientY - startY) / rect.height) * startVb[3];
        vb = [startVb[0] - dx, startVb[1] - dy, startVb[2], startVb[3]];
        setSvgViewBox(svg, vb);
      });

      const stopDrag = () => {
        if (!isDragging) return;
        isDragging = false;
        wrap.classList.remove('is-dragging');
      };
      svg.addEventListener('pointerup', stopDrag);
      svg.addEventListener('pointercancel', stopDrag);

      svg.addEventListener('dblclick', () => {
        vb = [...initViewBox];
        setSvgViewBox(svg, vb);
      });
    };

    const loadMermaid = () => {
      if (window.mermaid) return Promise.resolve(window.mermaid);
      if (mermaidLoader) return mermaidLoader;
      mermaidLoader = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = MERMAID_URL;
        script.async = true;
        script.onload = () => resolve(window.mermaid);
        script.onerror = (err) => {
          mermaidLoader = null;
          reject(err);
        };
        document.head.appendChild(script);
      });
      return mermaidLoader;
    };

    const collectMermaidNodes = () => {
      const highlightBlocks = document.querySelectorAll('#article-container figure.highlight.mermaid');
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
        wrap.className = 'mermaid-wrap';
        wrap.dataset.mermaidCode = code.trim();
        figure.replaceWith(wrap);
      });

      const codeBlocks = document.querySelectorAll(
        '#article-container pre > code.lang-mermaid, #article-container pre > code.language-mermaid'
      );
      codeBlocks.forEach((code) => {
        const pre = code.parentElement;
        if (!pre) return;
        const container = pre.closest('figure.highlight') || pre;
        const wrap = document.createElement('div');
        wrap.className = 'mermaid-wrap';
        wrap.dataset.mermaidCode = (code.textContent || '').trim();
        container.replaceWith(wrap);
      });

      const rawNodes = document.querySelectorAll('#article-container .mermaid:not(.mermaid-wrap):not(figure)');
      rawNodes.forEach((node) => {
        if (node.dataset.mermaidCode) return;
        node.classList.add('mermaid-wrap');
        node.dataset.mermaidCode = (node.textContent || '').trim();
      });

      return document.querySelectorAll('#article-container .mermaid-wrap[data-mermaid-code]');
    };

    const renderMermaid = async () => {
      const nodes = collectMermaidNodes();
      if (!nodes.length) return;
      try {
        const mermaid = await loadMermaid();
        mermaid.initialize({
          startOnLoad: false,
          theme: getMermaidTheme(),
          securityLevel: 'loose'
        });
        for (const node of nodes) {
          const code = node.dataset.mermaidCode;
          if (!code) continue;
          const id = 'mermaid-svg-' + (++renderSeq);
          try {
            const { svg, bindFunctions } = await mermaid.render(id, code);
            node.innerHTML = svg;
            if (typeof bindFunctions === 'function') bindFunctions(node);
            const svgEl = node.querySelector('svg');
            if (svgEl) {
              const initViewBox = getSvgViewBox(svgEl);
              setSvgViewBox(svgEl, initViewBox);
              attachViewerButton(node, svgEl, initViewBox);
              attachZoomPan(node, svgEl, initViewBox);
            }
          } catch (e) {
            node.textContent = code;
          }
        }
      } catch (err) {
        console.error('[Typecho-Butterfly] Failed to load Mermaid:', err);
      }
    };

    const initObserver = () => {
      if (window.__butterflyMermaidObserver) return;
      const observer = new MutationObserver((mutations) => {
        for (const m of mutations) {
          if (m.attributeName === 'data-theme') {
            renderMermaid();
            break;
          }
        }
      });
      observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
      window.__butterflyMermaidObserver = observer;
    };

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', () => {
        initObserver();
        renderMermaid();
      });
    } else {
      initObserver();
      renderMermaid();
    }

    document.addEventListener('pjax:complete', renderMermaid);
  })();
</script>
