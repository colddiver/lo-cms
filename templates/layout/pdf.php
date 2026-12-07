<?php
/**
 * Layout of a generated manual (dompdf): print styles only, no scripts, no remote files.
 *
 * @var \App\View\AppView $this
 * @var string $locale
 */
?>
<!DOCTYPE html>
<html lang="<?= h(str_replace('_', '-', $locale)) ?>">
<head>
<meta charset="utf-8">
<title><?= h($this->fetch('title')) ?></title>
<style>
@page { margin: 72pt 54pt 66pt 54pt; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; line-height: 1.4; color: #111; }
h1 { font-size: 18pt; margin: 0 0 12pt; page-break-before: always; page-break-after: avoid; }
h2 { font-size: 14pt; margin: 18pt 0 6pt; page-break-after: avoid; }
h3 { font-size: 12pt; margin: 14pt 0 4pt; page-break-after: avoid; }
h4 { font-size: 11pt; margin: 10pt 0 4pt; page-break-after: avoid; }
h5, h6 { font-size: 10pt; margin: 8pt 0 4pt; page-break-after: avoid; }
.label { font-size: 9pt; text-transform: uppercase; letter-spacing: .5pt; color: #555; margin: 10pt 0 2pt; }
p, ul, ol { margin: 0 0 6pt; }
table { border-collapse: collapse; width: 100%; margin: 0 0 8pt; }
th, td { border: .5pt solid #999; padding: 3pt 5pt; text-align: left; vertical-align: top; }
th { background: #eee; }
table.facts th, table.facts td { border: none; padding: 1pt 6pt 1pt 0; background: none; }
table.facts th { width: 30%; font-weight: bold; }
img { max-width: 100%; }
.muted { color: #555; }
.small { font-size: 8.5pt; }
.path { font-size: 8.5pt; color: #555; }
.competency { font-weight: bold; margin: 0 0 6pt; }
.cover { text-align: center; padding-top: 150pt; }
.cover .code { font-size: 13pt; color: #555; letter-spacing: 1pt; }
.cover .title { font-size: 26pt; font-weight: bold; margin: 8pt 0 24pt; }
.cover .manual { font-size: 18pt; margin-bottom: 60pt; }
.cover table.facts { width: 60%; margin: 0 auto; }
.licence { page-break-before: always; padding-top: 300pt; font-size: 9pt; }
.toc div { margin: 2pt 0; }
.toc .l1 { font-weight: bold; margin-top: 6pt; }
.toc .l2 { padding-left: 14pt; }
.toc .l3 { padding-left: 28pt; font-size: 9pt; }
.toc span.n { float: right; }
.index div { margin: 1pt 0; }
.index .d0 { font-weight: bold; margin-top: 6pt; }
.index .d1 { padding-left: 12pt; font-weight: bold; }
.index .d2 { padding-left: 24pt; }
.index .d3 { padding-left: 36pt; }
.index span.n { float: right; }
.part { page-break-before: always; }
</style>
</head>
<body>
<?= $this->fetch('content') ?>
</body>
</html>
