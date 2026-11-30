<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Print')</title>
    <style>
        :root {
            color-scheme: only light;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            color: #000;
            background: #fff;
            font-family: Georgia, "Times New Roman", serif;
            font-size: 12px;
            line-height: 1.35;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        .sheet {
            max-width: 1100px;
            margin: 0 auto;
            padding: 16px 18px 28px;
        }

        .toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid #bbb;
        }

        .toolbar .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1px solid #000;
            background: #fff;
            color: #000;
            padding: 8px 12px;
            font: 600 12px/1 system-ui, -apple-system, sans-serif;
            cursor: pointer;
        }

        .btn-primary {
            background: #000;
            color: #fff;
        }

        .masthead {
            margin-bottom: 18px;
            padding-bottom: 10px;
            border-bottom: 2px solid #000;
        }

        .masthead h1 {
            margin: 0;
            font-size: 22px;
            font-weight: 700;
            letter-spacing: -0.02em;
        }

        .masthead .meta {
            margin-top: 4px;
            font-size: 12px;
            color: #222;
        }

        .section {
            margin-top: 18px;
            page-break-inside: avoid;
        }

        .section + .section {
            margin-top: 22px;
        }

        .section-title {
            margin: 0 0 10px;
            font-size: 14px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            border-bottom: 1px solid #000;
            padding-bottom: 4px;
        }

        .round-title {
            margin: 12px 0 6px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .match-grid {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .match-grid .match-card {
            width: 100%;
        }

        .match-card {
            border: 1px solid #000;
            page-break-inside: avoid;
            background: #fff;
        }

        .match-card-single {
            max-width: 100%;
        }

        .match-card-single .side {
            min-height: 28px;
        }

        .match-card .side {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            padding: 4px 7px;
            min-height: 20px;
            align-items: center;
        }

        .match-card .side + .side {
            border-top: 1px solid #000;
        }

        .match-card .name {
            font-weight: 600;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 11px;
        }

        .match-card .score {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-weight: 700;
            flex-shrink: 0;
        }

        .match-card .sets {
            border-top: 1px solid #999;
            padding: 3px 7px;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 9px;
            color: #222;
        }

        .match-card .bye {
            border-top: 1px solid #999;
            padding: 2px 7px;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .winner .name {
            text-decoration: underline;
        }

        .bracket-diagram {
            display: flex;
            flex-direction: row;
            align-items: flex-start;
            gap: 0;
            width: max-content;
            max-width: 100%;
            overflow: visible;
        }

        .bracket-col {
            flex: 0 0 auto;
            width: 158px;
        }

        .bracket-col-label,
        .bracket-wires-label-spacer {
            height: 28px;
            margin-bottom: 6px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            text-align: center;
            line-height: 1.2;
        }

        .bracket-col-note {
            display: block;
            font-size: 8px;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #444;
        }

        .bracket-col-body,
        .bracket-wires-body {
            position: relative;
            height: var(--body-h);
            width: 100%;
        }

        .bracket-match {
            position: absolute;
            left: 0;
            right: 0;
            display: flex;
            align-items: center;
        }

        .bracket-match-inner {
            width: 100%;
        }

        .bracket-match-inner .match-card {
            width: 100%;
        }

        .bracket-wires {
            flex: 0 0 var(--wire-w);
            width: var(--wire-w);
        }

        .bracket-wire {
            position: absolute;
            left: 0;
            display: block;
            overflow: visible;
        }

        .print-page-bracket .masthead h1 {
            font-size: 18px;
        }

        .standings-grid {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .standings-block {
            page-break-inside: avoid;
        }

        .standings {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }

        .standings th,
        .standings td {
            border: 1px solid #000;
            padding: 4px 6px;
            text-align: left;
        }

        .standings th {
            font-weight: 700;
            background: #fff;
        }

        .standings td.num,
        .standings th.num {
            text-align: center;
            width: 2.2rem;
        }

        .footnote {
            margin-top: 20px;
            font-size: 10px;
            color: #333;
        }

        .page-break {
            break-before: page;
            page-break-before: always;
        }

        .print-page {
            page-break-inside: avoid;
        }

        @media print {
            .toolbar {
                display: none !important;
            }

            .sheet {
                max-width: none;
                padding: 0;
            }

            .bracket {
                max-width: none;
            }

            @page {
                size: portrait;
                margin: 10mm;
            }
        }

        @media screen {
            .print-page + .print-page,
            .print-page + .section.page-break {
                margin-top: 28px;
                padding-top: 20px;
                border-top: 2px dashed #999;
            }
        }

        @media screen {
            body {
                background: #f3f3f3;
            }

            .sheet {
                margin-top: 16px;
                margin-bottom: 24px;
                background: #fff;
                border: 1px solid #ccc;
                box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
            }
        }
    </style>
    @stack('head')
</head>
<body>
    <div class="sheet">
        @yield('content')
    </div>
    @stack('scripts')
</body>
</html>
