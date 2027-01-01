<style>
.adviser { max-width:850px; padding:32px; gap:28px; margin-top:28px; }
.adviser strong { font-size:1.2rem; }
.adviser span { font-size:.88rem; }
.portrait-swap { display:block; position:relative; width:180px; max-width:100%; height:180px; padding:0; margin:0 auto 18px; border:0; border-radius:18px; background:transparent; cursor:pointer; overflow:hidden; }
.portrait-swap .member-photo { margin:0; }
.portrait-alternate { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; object-position:center 25%; opacity:0; transition:opacity 180ms ease; background:#fff; }
.portrait-swap.show-alternate .portrait-alternate { opacity:1; }
@media (hover:hover) { .portrait-swap:hover .portrait-alternate { opacity:1; } }
.portrait-swap:focus-visible { outline:3px solid var(--green); outline-offset:4px; }
@media (prefers-reduced-motion:reduce) { .portrait-alternate { transition:none; } }

.adviser-photo { width:180px; height:180px; flex:0 0 180px; object-fit:cover; object-position:center 25%; border-radius:14px; border:1px solid var(--line); background:#fff; }
@media(max-width:560px) { .adviser { flex-direction:column; align-items:center; text-align:center; } }
.theme-toggle { display:inline-grid; place-items:center; width:38px; height:38px; padding:0; border:1px solid var(--line); border-radius:10px; background:var(--soft); color:var(--ink); cursor:pointer; }
.theme-toggle:focus-visible { outline:2px solid var(--green); outline-offset:3px; }
.theme-sun { display:none; }
[data-theme="dark"] .theme-sun { display:block; }
[data-theme="dark"] .theme-moon { display:none; }
.member-photo { display:block; width:180px; max-width:100%; height:180px; object-fit:cover; object-position:center 25%; margin:0 auto 18px; border-radius:18px; border:1px solid var(--line); background:#fff; }
.nav-wrap > .theme-toggle { flex:0 0 auto; margin-left:2px; }
.nav-wrap > nav { margin-left:auto; }
html[data-theme="dark"] { --ink:#e7f1eb; --muted:#b0c2b8; --line:#344d40; --soft:#101e17; --mint:#203e30; --green:#72d9ad; }
html[data-theme="dark"] body { background:#0c1711 !important; color:var(--ink) !important; }
html[data-theme="dark"] :is(header,.trust-grid,.feature,.step,.member,.modal-panel,.modal-head,.modal-close,.mobile-menu) { background:#192a20; color:var(--ink); border-color:var(--line); }
html[data-theme="dark"] :is(nav a,nav button,.brand,.title,.member h3,.feature h3,.step h3,.trust-item strong,.about-point strong) { color:var(--ink); }
html[data-theme="dark"] nav :is(a:hover,a.active,button:hover),html[data-theme="dark"] .feature:after { background:#203e30; }
html[data-theme="dark"] nav .login-btn { background:#087a55; color:#fff; }
html[data-theme="dark"] .step:before { color:#092b1d; }
html[data-theme="dark"] .adviser { background:#192f23; border-color:var(--line); }
html[data-theme="dark"] .adviser i { background:#244532; }
html[data-theme="dark"] .trust-item:after { color:#3c5948; }
@media(max-width:780px) { html[data-theme="dark"] #landingNavigation { background:#192a20; } .nav-wrap > .theme-toggle { margin-left:auto; } }
@media print { .theme-toggle { display:none !important; } }
</style>
