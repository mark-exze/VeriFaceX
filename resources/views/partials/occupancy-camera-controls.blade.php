<div class="occupancy-settings-toolbar">
    <label for="occupancyLinePosition">Counting line position</label>
    <input id="occupancyLinePosition" type="range" min="0.25" max="0.75" step="0.05" value="0.5">
    <button type="button" id="occupancySettingsButton" class="btn btn-secondary" aria-label="Camera B settings" aria-haspopup="dialog" aria-controls="occupancySettingsDialog"><i class="ri-settings-3-line" aria-hidden="true"></i></button>
</div>
<dialog id="occupancySettingsDialog" class="occupancy-settings-dialog" aria-labelledby="occupancySettingsTitle" aria-describedby="occupancySettingsDescription">
    <header class="occupancy-settings-header"><span class="occupancy-settings-icon"><i class="ri-settings-3-line" aria-hidden="true"></i></span><div><h3 id="occupancySettingsTitle">Camera B settings</h3><p id="occupancySettingsDescription">Adjust counting direction and camera zoom.</p></div></header>
    <div class="occupancy-settings-fields">
    <label>Person box<select id="occupancyPersonBox" class="form-input"><option value="full">Full body</option><option value="center">Small center box</option></select><small>Both modes count when the body center crosses the line. The small box makes the view clearer; detection still checks the whole person.</small></label>
    <label>View ratio<select id="occupancyViewRatio" class="form-input"><option value="original">Original camera ratio</option><option value="16/9">Landscape · 16:9</option><option value="4/3">Landscape · 4:3</option><option value="9/16">Portrait · 9:16</option><option value="3/4">Portrait · 3:4</option></select><small>Selected ratios crop the edges to fill the view. Original shows the full camera frame.</small></label>
    <label>Camera rotation<select id="occupancyViewRotation" class="form-input"><option value="0">Original · 0°</option><option value="90">Rotate clockwise · 90°</option><option value="180">Upside down · 180°</option><option value="270">Rotate counterclockwise · 90°</option></select></label>
    <label>Line orientation<select id="occupancyLineOrientation" class="form-input" autocomplete="off"><option value="vertical" selected>Vertical</option><option value="horizontal">Horizontal</option></select></label>
    <label>Entry direction<select id="occupancyLineDirection" class="form-input"><option value="normal">Top → bottom / Left → right</option><option value="reverse">Bottom → top / Right → left</option></select></label>
    <label>Camera zoom<input id="occupancyCameraZoom" type="range" min="1" max="1" step="0.1" value="1" disabled aria-describedby="occupancyZoomHelp"><small id="occupancyZoomHelp">Start Camera B to check zoom support.</small></label>
    </div>
    <footer class="occupancy-settings-footer"><small>Changes apply immediately and are remembered in this browser for this room.</small><button type="button" id="occupancySettingsClose" class="btn btn-primary" autofocus>Done</button></footer>
</dialog>
@once
<style>
.occupancy-settings-toolbar{display:flex;align-items:center;gap:12px;margin:10px 0 14px}
.occupancy-settings-toolbar label{flex:1;margin:0!important;min-width:0}
.occupancy-settings-toolbar>input{width:clamp(100px,24vw,180px);min-width:70px;accent-color:var(--vx-brand,#00845c)}
.occupancy-settings-toolbar .btn{display:grid;place-items:center;flex:0 0 40px;width:40px;height:40px;padding:0;font-size:18px}
.occupancy-settings-dialog{position:fixed;inset:0;margin:auto!important;width:min(460px,calc(100vw - 32px));max-width:none;max-height:calc(100dvh - 32px);padding:0;border:1px solid var(--vx-border,#d5e4dd);border-radius:18px;background:var(--vx-surface,#fff);color:var(--vx-text,#17231d);box-shadow:0 24px 70px #001b1833;overflow:auto}
.occupancy-settings-dialog::backdrop{background:#061e1980;backdrop-filter:blur(3px)}
.occupancy-settings-header{display:flex;align-items:center;gap:12px;padding:22px;border-bottom:1px solid var(--vx-border,#d5e4dd);background:var(--vx-brand-faint,#eef9f4);border-left:4px solid var(--vx-brand,#00845c)}
.occupancy-settings-icon{display:grid;place-items:center;flex:0 0 40px;height:40px;border-radius:11px;background:var(--vx-brand,#00845c);color:#fff;font-size:20px}
.occupancy-settings-header h3{margin:0;font-size:1.15rem;font-weight:750;color:inherit}
.occupancy-settings-header p{margin:5px 0 0;color:var(--vx-text-muted,#64748b);font-size:.8rem;line-height:1.5}
.occupancy-settings-fields{display:grid;gap:18px;padding:22px}
.occupancy-settings-fields label{display:grid!important;gap:8px;margin:0!important;color:inherit!important;font-size:.83rem}
.occupancy-settings-fields input[type=range]{width:100%;accent-color:var(--vx-brand,#00845c)}
.occupancy-settings-fields small{color:var(--vx-text-muted,#64748b);line-height:1.5;font-weight:400}
.occupancy-settings-footer{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:14px 22px;border-top:1px solid var(--vx-border,#d5e4dd)}
.occupancy-settings-footer small{color:var(--vx-text-muted,#64748b);font-size:.75rem}
</style>
@endonce
