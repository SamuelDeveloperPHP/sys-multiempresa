:root{color:#172536;background:#f6f8fb;font-family:system-ui,sans-serif;line-height:1.55}
*{box-sizing:border-box}
body{margin:0}
a{color:inherit;text-underline-offset:.2em}
a:focus-visible{outline:3px solid #008774;outline-offset:4px}
.wrap{width:min(1140px,calc(100% - 2.5rem));margin-inline:auto}
.site-header,.site-footer{background:#fff;border-block:1px solid #dce4eb}
.navigation,.overview-header,.navigation nav{display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap}
.navigation{min-height:4.5rem;padding-block:.75rem}
.brand{font-weight:800;text-decoration:none}
.hero{display:grid;grid-template-columns:1fr 1fr;align-items:center;gap:clamp(1.75rem,5vw,5rem);padding-block:clamp(3rem,8vw,7rem)}
h1,h2,h3,p{margin:0}
h1{font-size:clamp(2.5rem,5vw,4.5rem);line-height:1.04;letter-spacing:-.055em}
h2{font-size:clamp(1.65rem,3vw,2.25rem);line-height:1.15;letter-spacing:-.03em}
.lead{font-size:1.15rem;color:#48596c;margin-block:1.5rem}
.button{display:inline-block;background:#096456;color:#fff;padding:.8rem 1.25rem;border-radius:.65rem;font-weight:700;text-decoration:none}
.overview,.feature-grid article{background:#fff;border:1px solid #dce4eb;border-radius:1rem;padding:clamp(1rem,3vw,1.75rem)}
.overview{box-shadow:0 18px 50px #17253614}
.overview h2{font-size:1.2rem}
.overview small{color:#51647a}
.metrics{display:grid;grid-template-columns:repeat(3,1fr);gap:.4rem;margin-block:1.25rem}
.metrics div{background:#eef5f5;padding:.5rem;border-radius:.5rem}
.metrics dt{font-size:.8rem}
.metrics dd{margin:0;font-size:1.5rem;font-weight:800}
table{width:100%;border-collapse:collapse;text-align:left;font-size:.9rem}
th,td{padding:.55rem .15rem;border-bottom:1px solid #e4ebf1}
.status{display:inline-block;background:#e8effa;padding:.2rem .5rem;border-radius:.4rem}
.available{background:#e2f3eb}.maintenance{background:#ffefd7}
.demo{background:#142638;color:#f2f7fc;padding-block:3rem}
.demo p{max-width:70ch;margin-block:.75rem 1.5rem;color:#d3dfe9}
.demo iframe{display:block;border:1px solid #526579;border-radius:1rem;width:100%;height:clamp(28rem,60vw,47rem);background:#101d2a}
.demo-link{display:inline-block;margin-top:1rem}
.features{padding-block:3.5rem}
.feature-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:1rem;margin-top:1.5rem}
.feature-grid p{margin-top:.6rem;color:#48596c}
@media(max-width:760px){.hero,.feature-grid{grid-template-columns:1fr}.navigation nav{gap:.65rem}.demo iframe{height:42rem}}
