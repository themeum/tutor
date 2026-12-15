# MathJax

Vendored build used by `assets/src/js/v3/shared/atoms/Text.tsx` to render LaTeX
in read-only text (course builder titles, descriptions, quiz preview).

- Version: 4.1.3
- File: `tex-svg.js`, the combined TeX + SVG component. The SVG output is
  self-contained, so there are no webfont files to host next to it.
- Source: https://cdn.jsdelivr.net/npm/mathjax@4.1.3/tex-svg.js
- License: Apache-2.0, https://github.com/mathjax/MathJax/blob/master/LICENSE

To update, replace the file with the same combined component from the new
version and bump the version above. Do not use the `tex-chtml` builds here: they
fetch their webfonts at runtime and would need the whole font tree added too.
