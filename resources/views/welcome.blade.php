<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Universal Laravel Core — shared foundation, independent products.">
    <title>Universal Laravel Core</title>
    <style>
        :root { color-scheme: dark; font-family: Inter, ui-sans-serif, system-ui, sans-serif; background: #071b2a; color: #e8f1f7; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: radial-gradient(circle at 80% 10%, #16415a 0, transparent 36%), #071b2a; }
        main { width: min(1080px, calc(100% - 40px)); margin: 0 auto; padding: 12vh 0 72px; }
        .eyebrow { color: #f59e0b; font-size: .78rem; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; }
        h1 { max-width: 800px; margin: 20px 0; font-size: clamp(2.6rem, 7vw, 5.6rem); line-height: .98; letter-spacing: -.055em; }
        h1 span { color: #f59e0b; }
        .lead { max-width: 680px; color: #b8c9d5; font-size: clamp(1rem, 2vw, 1.25rem); line-height: 1.7; }
        .layers { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; margin-top: 54px; }
        .layer { border: 1px solid #28506a; border-radius: 16px; background: #0d293b; padding: 22px; }
        .layer strong { display: block; color: #fff; margin-bottom: 9px; }
        .layer p { margin: 0; color: #a9bdca; font-size: .93rem; line-height: 1.6; }
        footer { margin-top: 56px; color: #7893a5; font-size: .82rem; }
    </style>
</head>
<body>
<main>
    <div class="eyebrow">Shared foundation · Independent products</div>
    <h1>One Core.<br><span>Many Products.</span></h1>
    <p class="lead">Universal Laravel Core is the reusable foundation for building independent business software — from E-commerce and LMS to School, Hospital, HRM, CRM and ERP platforms.</p>
    <section class="layers" aria-label="Platform architecture">
        <article class="layer"><strong>Universal Core</strong><p>Identity, permissions, tenancy, branches, audit, APIs and shared infrastructure.</p></article>
        <article class="layer"><strong>Independent Products</strong><p>Each product owns its business rules, interface, database migrations and release lifecycle.</p></article>
        <article class="layer"><strong>Optional Addons</strong><p>Declared extensions with explicit dependencies, safe lifecycle controls and independent tests.</p></article>
        <article class="layer"><strong>Commercial Delivery</strong><p>Versioned packages designed for independent installation, updates and licensing.</p></article>
    </section>
    <footer>Universal Laravel Core · Platform foundation</footer>
</main>
</body>
</html>
