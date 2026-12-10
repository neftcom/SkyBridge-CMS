"""Synthetic native solar results over the real Position mesh in the WebGL fixture."""
import json

SOLAR_LABELS = (' native_metrics native_metrics_notice native_metric_limit native_metric_unknown native_metric_flat '
                'native_latitude native_longitude native_height native_slope native_aspect native_state '
                'gradient_map_title gradient_map_notice gradient_cell gradient_arrows '
                'solar_analysis solar_analysis_limit solar_incidence_angle solar_clearance solar_shadow_map solar_duration_map '
                'solar_shadow_help solar_duration_help solar_bins solar_distances solar_altitude solar_incidence_map solar_factor '
                'solar_samples solar_lit solar_dark solar_unknown solar_clear solar_obstructed solar_back_facing solar_contact '
                'solar_lit_fraction solar_surface_layer solar_surface_notice')


def add_solar_fixture(model, camera_faces):
    # This fixture tests rendering, not real ephemerides. Keep the actual
    # terrain/face identity and explicitly synthetic native solar samples.
    faces = model['local']['surface']['faces']
    nodes = [None] * len(model['local']['surface']['vertices'])
    cell_indices = []
    for face, triangle in zip(faces, json.loads(camera_faces), strict=True):
        for i, n in zip((face['a'], face['b'], face['c']), triangle, strict=True):
            assert nodes[i] in (None, n)
            nodes[i] = n
        row, col = divmod(min(triangle), 3)
        cell_indices.append(row * 2 + col)
    assert sorted(cell_indices) == [0, 0, 1, 1, 2, 2, 3, 3]
    assert None not in nodes
    o = model['observation']
    source, dataset = (o['terrain_surface'][k] for k in ('source_sha256', 'dataset_sha256'))
    viewport = {'column_start': 0, 'column_end': 2, 'row_start': 0, 'row_end': 2}
    common = {'format': 1, 'source_sha256': source, 'dataset_sha256': dataset, 'plan_sha256': 'c'*64,
              'viewport': viewport, 'total_cells': 4}
    metrics = [dict(row=r, column=c, state='ok',
                    center={'latitude': str(51.4729 + .01*r), 'longitude': str(-.005+.01*c)},
                    center_height_m=str(11+r+c), slope_degrees='0', aspect_degrees=None)
               for r in range(2) for c in range(2)]
    model['native_terrain_metrics'] = dict(common, state='complete', available_cells=4, flat_cells=4,
                                           result_sha256='e'*64, cells=metrics)
    epochs = [f['epoch'] for f in model['timeline']['frames']]
    step = epochs[1]-epochs[0]
    end = epochs[-1]+1
    total = end-epochs[0]
    frames = []
    for i, epoch in enumerate(epochs):
        state = ['sampled-clear', 'sampled-obstructed', 'sampled-contact', 'unknown'][i]
        factor = ['0.5', '0', None, None][i]
        cell = dict(shadow_state=state, sampled_direct_factor=factor, incidence_cosine='0.5',
                    unoccluded_projected_factor='0.5', solar_altitude_degrees='45', solar_azimuth_degrees='90',
                    sampled_clearance_degrees=['5', '-5', '0', None][i], available_radial_samples=2)
        frames.append(dict(epoch=epoch, result_sha256='f'*64, cells=[dict(cell) for _ in metrics]))
    duration = [dict(sampled_lit_bin_seconds=step, sampled_dark_bin_seconds=total-step, unknown_bin_seconds=0,
                     sampled_lit_fraction=str(step/total)) for _ in metrics]
    model['native_terrain_solar'] = dict(common, mode='both', state='ready', engine=o['engine'],
        observation_sha256=model['binding']['observation_sha256'], track_sha256=o['track_sha256'],
        epochs=epochs, start_utc=epochs[0], end_utc_exclusive=end, step_seconds=step,
        distances_m=['25', '100'], frames=frames,
        duration=dict(result_sha256='a'*64, bins=(total+step-1)//step, cells=duration),
        surface_binding=dict(format=1, source_sha256=source, columns=3, rows=3,
                             node_indices=nodes, cell_indices=cell_indices))
    return json.dumps(model, ensure_ascii=False).encode()


def check_solar_surface(page):
    before = page.evaluate('() => fixture.timeline.index()')
    identity = page.evaluate('() => [fixture.adapters.cesium.scene_sha256,fixture.adapters.three.scene_sha256]')
    toggle = page.locator('[data-solar-surface]')
    assert toggle.is_enabled() and not toggle.is_checked()
    def frame(i):
        assert page.evaluate('(i)=>fixture.timeline.setFrame(i)', i)
    def paint(color):
        page.wait_for_function("""color => [fixture.adapters.cesium,fixture.adapters.three]
            .every(a=>a.terrainPaintColor('face-0')===color)""", arg=color)
    def select(face):
        assert page.evaluate("""id => fixture.controller.select(1,{observation_sha256:fixture.models.binding.observation_sha256,
            scene_sha256:fixture.adapters.three.scene_sha256,selected:id})""",face)
    select(None)
    frame(0)
    toggle.check()
    assert page.locator('[data-native-solar-surface-status]').is_visible()
    paint('#d7b85c')
    frame(1)
    paint('#465c91')
    select('face-0')
    paint('#ffff00')
    select(None)
    paint('#465c91')
    page.locator('[data-view-tab="ground"]').click()
    polygon = page.locator('[data-terrain-plan-object="face-0"]')
    assert polygon.get_attribute('fill') == '#465c91'
    assert not page.locator('[data-terrain-height-legend]').is_visible()
    page.locator('[data-view-tab="solar"]').click()
    page.locator('[data-result-tab="solar-cells"]').click()
    page.locator('[data-native-solar-cell="0/0"] rect').click()
    assert page.evaluate('() => fixture.adapters.cesium.selected()') == 'face-0'
    assert page.locator('[data-solar-cell-select="0"]').get_attribute('aria-pressed') == 'true'
    frame(2)
    assert page.locator('[data-native-solar-cell="0/0"] rect').get_attribute('fill') == '#a761a5'
    frame(3)
    assert page.locator('[data-native-solar-cell="0/0"] rect').get_attribute('fill') == '#aeb8bf'
    page.locator('[data-solar-map-mode]').select_option('duration')
    select(None)
    paint('#9d9968')
    frame(0)
    paint('#9d9968')
    page.locator('[data-solar-map-mode]').select_option('frames')
    page.locator('[data-view-tab="sphere"]').click()
    toggle.uncheck()
    paint('#668b63')
    assert not page.locator('[data-native-solar-surface-status]').is_visible()
    frame(before)
    assert page.evaluate('() => [fixture.adapters.cesium.scene_sha256,fixture.adapters.three.scene_sha256]') == identity
    print('VEDA_SOLAR_SURFACE_BROWSER=PASS native palette, selection, time, duration and original colours')
