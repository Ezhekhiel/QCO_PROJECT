// Bootstrap
import * as bootstrap from "bootstrap";
import "bootstrap/dist/css/bootstrap.min.css";
import "bootstrap-icons/font/bootstrap-icons.min.css";

// OverlayScrollbars
import { OverlayScrollbars } from "overlayscrollbars";
import "overlayscrollbars/overlayscrollbars.css";

// ApexCharts
import ApexCharts from "apexcharts";
import "apexcharts/dist/apexcharts.css";

// Font lokal
import "@fontsource/source-sans-3/400.css";
import "@fontsource/source-sans-3/600.css";
import "@fontsource/source-sans-3/700.css";

// Alpine.js (digunakan pada komponen Breeze/profile)
import Alpine from "alpinejs";

// jQuery
import $ from "jquery";

// SweetAlert2
import Swal from "sweetalert2";
import "sweetalert2/dist/sweetalert2.min.css";

window.bootstrap = bootstrap;
window.OverlayScrollbarsGlobal = { OverlayScrollbars };
window.ApexCharts = ApexCharts;
window.Alpine = Alpine;
window.$ = $;
window.jQuery = $;
window.Swal = Swal;

Alpine.start();
