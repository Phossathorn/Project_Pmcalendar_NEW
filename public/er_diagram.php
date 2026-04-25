<?php

declare(strict_types=1);

session_start();
if (($_SESSION['authenticated'] ?? false) !== true) {
    header('Location: index.php');
    exit;
}

header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ER Diagram - db_pmmachine</title>
    <style>
        :root {
            --bg: #f5f7fb;
            --card: #ffffff;
            --ink: #1f2937;
            --muted: #6b7280;
            --line: #cbd5e1;
            --line-strong: #64748b;
            --accent: #0f766e;
            --accent-2: #b45309;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: "Segoe UI", Tahoma, sans-serif;
            color: var(--ink);
            background:
                radial-gradient(circle at 10% 10%, #e0f2fe 0%, transparent 28%),
                radial-gradient(circle at 85% 20%, #fee2e2 0%, transparent 30%),
                var(--bg);
        }
        .wrap {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
        }
        .title {
            font-size: 22px;
            font-weight: 700;
            letter-spacing: 0.2px;
        }
        .sub {
            color: var(--muted);
            font-size: 13px;
            margin-top: 2px;
        }
        .btns {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        button {
            border: 1px solid transparent;
            border-radius: 10px;
            padding: 10px 14px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s ease;
        }
        .btn-svg {
            background: var(--accent);
            color: #fff;
        }
        .btn-png {
            background: #1d4ed8;
            color: #fff;
        }
        .btn-note {
            background: #fff;
            border-color: var(--line);
            color: var(--ink);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            padding: 10px 14px;
            border-radius: 10px;
            font-weight: 600;
        }
        button:hover,
        .btn-note:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.1);
        }
        .panel {
            background: var(--card);
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.08);
            overflow: hidden;
        }
        .diagram-wrap {
            overflow: auto;
            border-top: 1px solid #eef2f7;
        }
        #erdSvg {
            width: 100%;
            min-width: 1200px;
            height: auto;
            display: block;
            background: #fbfdff;
        }
        .hint {
            padding: 10px 16px;
            font-size: 13px;
            color: var(--muted);
            border-top: 1px solid #eef2f7;
            background: #fafcff;
        }
        @media (max-width: 768px) {
            .title { font-size: 18px; }
            .sub { font-size: 12px; }
        }
    </style>
</head>
<body>
<div class="wrap">
    <div class="toolbar">
        <div>
            <div class="title">ER Diagram: db_pmmachine</div>
            <div class="sub">Core flow + legacy/trial flow (updated <?= htmlspecialchars(date('Y-m-d H:i')) ?>)</div>
        </div>
        <div class="btns">
            <button type="button" class="btn-svg" id="downloadSvgBtn">Download SVG</button>
            <button type="button" class="btn-png" id="downloadPngBtn">Download PNG</button>
            <a class="btn-note" href="javascript:history.back()">Back</a>
        </div>
    </div>

    <div class="panel">
        <div class="diagram-wrap">
            <svg id="erdSvg" viewBox="0 0 1900 1060" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="ER Diagram">
                <defs>
                    <marker id="arrow" markerWidth="10" markerHeight="7" refX="10" refY="3.5" orient="auto">
                        <polygon points="0 0, 10 3.5, 0 7" fill="#64748b"/>
                    </marker>
                    <style>
                        .entity-box { fill: #ffffff; stroke: #334155; stroke-width: 1.4; rx: 12; }
                        .entity-head-core { fill: #dbeafe; }
                        .entity-head-legacy { fill: #fde68a; }
                        .entity-title { font: 700 18px "Segoe UI", Tahoma, sans-serif; fill: #111827; }
                        .field { font: 14px "Consolas", "Courier New", monospace; fill: #1f2937; }
                        .pk { fill: #0f766e; font-weight: 700; }
                        .fk { fill: #b45309; font-weight: 700; }
                        .rel { stroke: #64748b; stroke-width: 2; fill: none; marker-end: url(#arrow); }
                        .group-title { font: 700 20px "Segoe UI", Tahoma, sans-serif; }
                        .legend { font: 13px "Segoe UI", Tahoma, sans-serif; fill: #334155; }
                        .note-box { fill: #f8fafc; stroke: #94a3b8; stroke-dasharray: 6 5; rx: 10; }
                    </style>
                </defs>

                <text x="40" y="44" class="group-title" fill="#0f172a">Core Flow</text>
                <text x="1360" y="44" class="group-title" fill="#92400e">Legacy / Trial Flow</text>

                <g transform="translate(40,70)">
                    <rect class="entity-box" width="300" height="240"/>
                    <rect class="entity-head-core" width="300" height="42"/>
                    <text x="14" y="27" class="entity-title">machines</text>
                    <text x="14" y="66" class="field pk">PK machine_id</text>
                    <text x="14" y="90" class="field">machine_code (UQ)</text>
                    <text x="14" y="114" class="field">machine_name</text>
                    <text x="14" y="138" class="field">area</text>
                    <text x="14" y="162" class="field">rank_code</text>
                    <text x="14" y="186" class="field">pm_team</text>
                    <text x="14" y="210" class="field">is_active</text>
                </g>

                <g transform="translate(410,70)">
                    <rect class="entity-box" width="320" height="260"/>
                    <rect class="entity-head-core" width="320" height="42"/>
                    <text x="14" y="27" class="entity-title">pm_programs</text>
                    <text x="14" y="66" class="field pk">PK program_id</text>
                    <text x="14" y="90" class="field fk">FK machine_id -&gt; machines.machine_id</text>
                    <text x="14" y="114" class="field">cycle_code</text>
                    <text x="14" y="138" class="field">interval_months</text>
                    <text x="14" y="162" class="field">program_label</text>
                    <text x="14" y="186" class="field">is_active</text>
                    <text x="14" y="210" class="field">UQ(machine_id, cycle_code)</text>
                    <text x="14" y="234" class="field">created_at, updated_at</text>
                </g>

                <g transform="translate(800,70)">
                    <rect class="entity-box" width="340" height="250"/>
                    <rect class="entity-head-core" width="340" height="42"/>
                    <text x="14" y="27" class="entity-title">pm_schedules</text>
                    <text x="14" y="66" class="field pk">PK schedule_id</text>
                    <text x="14" y="90" class="field fk">FK program_id -&gt; pm_programs.program_id</text>
                    <text x="14" y="114" class="field">plan_year, plan_month, due_date</text>
                    <text x="14" y="138" class="field">schedule_status</text>
                    <text x="14" y="162" class="field">source_type</text>
                    <text x="14" y="186" class="field">UQ(program_id, year, month)</text>
                    <text x="14" y="210" class="field">created_at, updated_at</text>
                </g>

                <g transform="translate(1210,70)">
                    <rect class="entity-box" width="360" height="290"/>
                    <rect class="entity-head-core" width="360" height="42"/>
                    <text x="14" y="27" class="entity-title">pm_records_v2</text>
                    <text x="14" y="66" class="field pk">PK record_id</text>
                    <text x="14" y="90" class="field fk">FK schedule_id -&gt; pm_schedules.schedule_id</text>
                    <text x="14" y="114" class="field">performed_date</text>
                    <text x="14" y="138" class="field">technician</text>
                    <text x="14" y="162" class="field">action_status, work_state</text>
                    <text x="14" y="186" class="field">checklist_json (JSON)</text>
                    <text x="14" y="210" class="field">work_detail, issue_detail</text>
                    <text x="14" y="234" class="field">created_by</text>
                    <text x="14" y="258" class="field">created_at, updated_at</text>
                </g>

                <g transform="translate(520,390)">
                    <rect class="entity-box" width="290" height="200"/>
                    <rect class="entity-head-core" width="290" height="42"/>
                    <text x="14" y="27" class="entity-title">pm_program_months</text>
                    <text x="14" y="66" class="field pk">PK program_month_id</text>
                    <text x="14" y="90" class="field fk">FK program_id -&gt; pm_programs.program_id</text>
                    <text x="14" y="114" class="field">plan_month (1..12)</text>
                    <text x="14" y="138" class="field">due_day (1..28)</text>
                    <text x="14" y="162" class="field">UQ(program_id, plan_month)</text>
                </g>

                <g transform="translate(930,390)">
                    <rect class="entity-box" width="280" height="190"/>
                    <rect class="entity-head-core" width="280" height="42"/>
                    <text x="14" y="27" class="entity-title">pm_checklist_items</text>
                    <text x="14" y="66" class="field pk">PK checklist_id</text>
                    <text x="14" y="90" class="field">title</text>
                    <text x="14" y="114" class="field">sort_order</text>
                    <text x="14" y="138" class="field">is_active</text>
                    <text x="14" y="162" class="field">created_at, updated_at</text>
                </g>

                <g transform="translate(1240,430)">
                    <rect class="entity-box" width="330" height="210"/>
                    <rect class="entity-head-core" width="330" height="42"/>
                    <text x="14" y="27" class="entity-title">activity_logs</text>
                    <text x="14" y="66" class="field pk">PK log_id</text>
                    <text x="14" y="90" class="field">event_type, status, action_title</text>
                    <text x="14" y="114" class="field">username, display_name</text>
                    <text x="14" y="138" class="field">machine_code, machine_name</text>
                    <text x="14" y="162" class="field">schedule_id, record_id (no FK)</text>
                    <text x="14" y="186" class="field">detail_summary, created_at</text>
                </g>

                <g transform="translate(1360,100)">
                    <rect class="entity-box" width="250" height="230"/>
                    <rect class="entity-head-legacy" width="250" height="42"/>
                    <text x="14" y="27" class="entity-title">pmcalenda</text>
                    <text x="14" y="66" class="field pk">PK machine_order</text>
                    <text x="14" y="90" class="field">machine_code (UQ)</text>
                    <text x="14" y="114" class="field">machine_name</text>
                    <text x="14" y="138" class="field">area, technician</text>
                    <text x="14" y="162" class="field">priority_level</text>
                    <text x="14" y="186" class="field">maintenance_cycle</text>
                    <text x="14" y="210" class="field">last_maintenance_date</text>
                </g>

                <g transform="translate(1650,120)">
                    <rect class="entity-box" width="230" height="220"/>
                    <rect class="entity-head-legacy" width="230" height="42"/>
                    <text x="14" y="27" class="entity-title">pm_calendar_schedule</text>
                    <text x="14" y="66" class="field pk">PK schedule_id</text>
                    <text x="14" y="90" class="field fk">FK machine_order</text>
                    <text x="14" y="114" class="field">plan_year, plan_month</text>
                    <text x="14" y="138" class="field">planned_cycle</text>
                    <text x="14" y="162" class="field">due_date, status</text>
                    <text x="14" y="186" class="field">created_at, updated_at</text>
                </g>

                <path class="rel" d="M340 190 C370 190, 380 190, 410 190"/>
                <text x="354" y="178" class="legend">1:N</text>

                <path class="rel" d="M730 190 C760 190, 770 190, 800 190"/>
                <text x="744" y="178" class="legend">1:N</text>

                <path class="rel" d="M1140 195 C1170 195, 1180 195, 1210 195"/>
                <text x="1154" y="182" class="legend">1:N</text>

                <path class="rel" d="M570 330 C570 360, 620 360, 665 390"/>
                <text x="600" y="362" class="legend">1:N</text>

                <path class="rel" d="M1365 480 C1335 480, 1320 505, 1240 505" stroke-dasharray="5 6"/>
                <path class="rel" d="M1365 500 C1335 500, 1320 230, 1210 230" stroke-dasharray="5 6"/>
                <text x="1265" y="468" class="legend">logical link only</text>

                <path class="rel" d="M1610 220 C1625 220, 1635 220, 1650 220"/>
                <text x="1618" y="206" class="legend">1:N</text>

                <rect x="900" y="620" width="660" height="120" class="note-box"/>
                <text x="920" y="655" class="legend">Note:</text>
                <text x="965" y="655" class="legend">`pm_checklist_items` is a master list.</text>
                <text x="920" y="680" class="legend">Record checklist snapshot is stored in `pm_records_v2.checklist_json` (no FK).</text>
                <text x="920" y="705" class="legend">`activity_logs` keeps audit trail and uses logical references to schedule/record.</text>
            </svg>
        </div>
        <div class="hint">
            Tip: zoom browser to 90% or 80% for full view, then use Download PNG/SVG for shareable output.
        </div>
    </div>
</div>

<script>
    (function () {
        const svgEl = document.getElementById('erdSvg');
        const svgBtn = document.getElementById('downloadSvgBtn');
        const pngBtn = document.getElementById('downloadPngBtn');

        function getSvgString() {
            const cloned = svgEl.cloneNode(true);
            cloned.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
            cloned.setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
            return '<?xml version="1.0" encoding="UTF-8"?>\n' + new XMLSerializer().serializeToString(cloned);
        }

        function downloadBlob(filename, blob) {
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
        }

        svgBtn.addEventListener('click', function () {
            const svgString = getSvgString();
            const blob = new Blob([svgString], { type: 'image/svg+xml;charset=utf-8' });
            downloadBlob('db_pmmachine_erd.svg', blob);
        });

        pngBtn.addEventListener('click', function () {
            const svgString = getSvgString();
            const svgBlob = new Blob([svgString], { type: 'image/svg+xml;charset=utf-8' });
            const url = URL.createObjectURL(svgBlob);
            const img = new Image();
            img.onload = function () {
                const scale = 2;
                const vb = svgEl.viewBox.baseVal;
                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.floor(vb.width * scale));
                canvas.height = Math.max(1, Math.floor(vb.height * scale));
                const ctx = canvas.getContext('2d');
                if (!ctx) {
                    URL.revokeObjectURL(url);
                    return;
                }
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                canvas.toBlob(function (blob) {
                    if (blob) {
                        downloadBlob('db_pmmachine_erd.png', blob);
                    }
                    URL.revokeObjectURL(url);
                }, 'image/png', 1);
            };
            img.onerror = function () {
                URL.revokeObjectURL(url);
                alert('Could not render PNG from SVG.');
            };
            img.src = url;
        });
    })();
</script>
</body>
</html>

