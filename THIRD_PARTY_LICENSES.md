# Third-Party Licenses & Notices

ZonPHP is licensed under the **GNU General Public License v3.0** (see [LICENSE](LICENSE)).
This file lists the third-party assets bundled in the repository and the third-party libraries loaded at runtime via Content Delivery Networks (CDNs).

---

## 1. Vendored Assets in This Repository

### flag-icons (`ZonPHP/inc/images/{de,en,fr,nl}.svg`)
- **Project:** [lipis/flag-icons](https://github.com/lipis/flag-icons)
- **License:** MIT License

```text
The MIT License (MIT)

Copyright (c) 2013 Panayiotis Lipiridis

Permission is hereby granted, free of charge, to any person obtaining a copy of
this software and associated documentation files (the "Software"), to deal in
the Software without restriction, including without limitation the rights to
use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies
of the Software, and to permit persons to whom the Software is furnished to do
so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

---

## 2. Runtime Libraries Loaded via CDN

The following open-source libraries are loaded by visitors' browsers from public CDNs and are **not** vendored in this repository. All are compatible with GPL-3.0:

| Library | Version | CDN | License |
| :--- | :--- | :--- | :--- |
| [jQuery](https://jquery.com/) | 3.7.0 | `ajax.googleapis.com` | MIT |
| [jQuery UI](https://jqueryui.com/) (incl. Blitzer theme CSS) | 1.13.2 / 1.11.4 | `ajax.googleapis.com` | MIT |
| [Bootstrap](https://getbootstrap.com/) | 5.3.0 / 5.3.1 | `cdn.jsdelivr.net` / `cdnjs.cloudflare.com` | MIT |
| [Bootstrap Datepicker](https://github.com/uxsolutions/bootstrap-datepicker) (incl. `de`, `en-GB`, `fr`, `nl` locales) | 1.9.0 | `cdnjs.cloudflare.com` | Apache-2.0 |
| [Font Awesome Free](https://fontawesome.com/) | 5.1.0 | `cdnjs.cloudflare.com` | CC BY 4.0 (icons), SIL OFL 1.1 (fonts), MIT (CSS) |
| [Moment.js](https://momentjs.com/) | 2.29.4 | `cdnjs.cloudflare.com` | MIT |
| [Moment Timezone](https://momentjs.com/timezone/) | 0.5.43 | `cdnjs.cloudflare.com` | MIT |
| [Chart.js](https://www.chartjs.org/) | 4.4 | `cdn.jsdelivr.net` | MIT |
| [chartjs-plugin-crosshair](https://github.com/AbelHeinsbroek/chartjs-plugin-crosshair) | 2.x | `cdn.jsdelivr.net` | MIT |
| [chartjs-plugin-zoom](https://www.chartjs.org/chartjs-plugin-zoom/) | 2.x | `cdn.jsdelivr.net` | MIT |
| [chartjs-adapter-date-fns](https://github.com/chartjs/chartjs-adapter-date-fns) (bundles `date-fns`) | 3.0.0 | `cdn.jsdelivr.net` | MIT |
| [Hammer.js](https://hammerjs.github.io/) | 2.0.8 | `cdn.jsdelivr.net` | MIT |
