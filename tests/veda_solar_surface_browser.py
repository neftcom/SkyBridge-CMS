"""Synthetic native solar results over the real Position mesh in the WebGL fixture."""
import json

SOLAR_LABELS = (' native_metrics native_metrics_notice native_metric_limit native_metric_unknown native_metric_flat '
                'native_latitude native_longitude native_height native_slope native_aspect native_state '
                'gradient_map_title gradient_map_notice gradient_cell gradient_arrows '
                'solar_analysis solar_analysis_limit solar_incidence_angle solar_clearance solar_shadow_map solar_duration_map '
                'solar_shadow_help solar_duration_help solar_bins solar_distances solar_altitude solar_incidence_map solar_factor '
                'solar_samples solar_lit solar_dark solar_unknown solar_clear solar_obstructed solar_back_facing solar_contact '
                'solar_lit_fraction solar_surface_layer solar_surface_notice solar_windows solar_cache_reuse solar_cache_computed '
                'section_solar_dynamic section_solar_dynamic_limit section_solar_dynamic_notice section_solar_dynamic_stale '
                'section_solar_unavailable section_solar_boundary section_solar_distance section_solar_horizon section_solar_peak')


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
    p=model['native_terrain_solar'];p['format']=2
    bins=p['duration']['bins'];work=(len(epochs)+bins)*4
    p['window_plan']=dict(format=1,algorithm='native-solar-aligned-window-v1',frame_windows=[viewport],duration_windows=[viewport],
        potential_cell_times=work,potential_radial_samples=work*2,api_calls=len(epochs)+1)
    p['cache']=dict(hits=3,computed=len(epochs)-2,stored=1)
    for frame in p['frames']:frame['window_sha256']=['f'*64]
    p['duration']['window_sha256']=['a'*64]
    # Synthetic section shadows use the existing exact section point IDs.
    points = [dict(point_id=f'section-point-{i}', distance_m=str(d), height_m=str(11+i),
                   latitude='51.4779', longitude=str(lon), state='ok')
              for i, (d, lon) in enumerate([(-25, -.001), (0, 0), (25, .001)])]
    section_frames=[]
    for i, epoch in enumerate(epochs):
        states=[['sampled-clear','sampled-obstructed','unknown'],
                ['sampled-obstructed','sampled-clear','sampled-clear'],
                ['sampled-contact','sampled-contact','sampled-contact'],
                ['unknown','unknown','unknown']][i]
        rows=[]
        for state in states:
            known=state!='unknown'
            rows.append(dict(solar_state=state,solar_altitude_degrees='45' if known else None,
                solar_azimuth_degrees='90' if known else None,maximum_sampled_altitude_degrees='0' if known else None,
                sampled_clearance_degrees={'sampled-clear':'45','sampled-obstructed':'-45','sampled-contact':'0'}.get(state),
                peak_distance_m='100' if known else None,available_samples=2 if known else 0))
        pairs=[[j-1,j] for j in range(1,len(states)) if
               {states[j-1],states[j]}=={'sampled-clear','sampled-obstructed'}]
        section_frames.append(dict(epoch=epoch,result_sha256='f'*64,rows=rows,boundaries=pairs))
    model['section_solar_timeline']=dict(format=1,plan_sha256=common['plan_sha256'],dataset_sha256=dataset,
        terrain_sha256=o['terrain_sha256'],section_sha256=o['section_sha256'],track_sha256=o['track_sha256'],
        observation_sha256=model['binding']['observation_sha256'],engine=o['engine'],bearing=90,epochs=epochs,
        points=points,state='ready',distances_m=['25','100'],frames=section_frames)
    model['section_solar_timeline']['cache']=dict(hits=2,computed=1,stored=1)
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
    assert page.locator('[data-solar-window-receipts] li').count()==1
    assert '3 / 5' in page.locator('[data-solar-map-source]').inner_text()
    page.locator('[data-solar-cell-select="0"]').focus()
    page.evaluate("() => {window.stableSolarNodes=[document.querySelector('[data-native-solar-cell]'),document.querySelector('[data-solar-cell-select]')];}")
    frame(2)
    assert page.locator('[data-native-solar-cell="0/0"] rect').get_attribute('fill') == '#a761a5'
    assert page.evaluate("() => stableSolarNodes[0]===document.querySelector('[data-native-solar-cell]')&&stableSolarNodes[1]===document.activeElement")
    frame(3)
    assert page.locator('[data-native-solar-cell="0/0"] rect').get_attribute('fill') == '#aeb8bf'
    page.locator('select[data-solar-map-mode]').select_option('duration')
    select(None)
    paint('#9d9968')
    page.evaluate("() => window.periodNode=document.querySelector('[data-native-solar-cell]')")
    frame(0)
    paint('#9d9968')
    assert page.evaluate("() => periodNode===document.querySelector('[data-native-solar-cell]')")
    page.locator('select[data-solar-map-mode]').select_option('frames')
    page.locator('[data-view-tab="sphere"]').click()
    toggle.uncheck()
    paint('#668b63')
    assert not page.locator('[data-native-solar-surface-status]').is_visible()
    frame(before)
    assert page.evaluate('() => [fixture.adapters.cesium.scene_sha256,fixture.adapters.three.scene_sha256]') == identity
    print('VEDA_SOLAR_SURFACE_BROWSER=PASS native palette, selection, time, duration and original colours')


def check_section_solar_timeline(page):
    before=page.evaluate('() => fixture.timeline.index()')
    identity=page.locator('[data-section-trace]').get_attribute('points')
    toggle=page.locator('input[data-section-shadow-toggle]')
    assert toggle.is_enabled() and toggle.is_checked()
    page.locator('[data-result-tab="section-shadow"]').click()
    def frame(i):
        assert page.evaluate('(i)=>fixture.timeline.setFrame(i)',i)
        assert page.locator('[data-section-shadow-rows] tr').count()==3
        assert '2 / 3' in page.locator('[data-section-shadow-source]').inner_text()
        assert page.locator('[data-section-trace]').get_attribute('points')==identity
    frame(0)
    assert page.locator('[data-section-shadow-state="sampled-clear"]').count()==1
    assert page.locator('[data-section-shadow-state="sampled-obstructed"]').count()==1
    assert page.locator('[data-section-shadow-state="unknown"]').count()==1
    assert page.locator('[data-section-shadow-boundary]').count()==1
    assert page.locator('[data-section-shadow-boundaries] li').count()==1
    assert page.locator('[data-section-solar-incoming]').count()==1
    frame(2)
    assert page.locator('[data-section-shadow-state="sampled-contact"]').count()==3
    assert page.locator('[data-section-shadow-boundary]').count()==0
    frame(3)
    assert page.locator('[data-section-shadow-state="unknown"]').count()==3
    assert page.locator('[data-section-shadow-boundary]').count()==0
    toggle.uncheck()
    assert page.locator('[data-section-shadow-state]').count()==0
    assert not page.locator('[data-section-shadow-legend]').is_visible()
    assert page.locator('[data-section-shadow-rows] tr').count()==3
    toggle.check()
    frame(before)
    page.locator('[data-result-tab="terrain"]').click()
    print('VEDA_SECTION_SOLAR_TIMELINE_BROWSER=PASS exact time, markers, boundary brackets, toggle and unchanged section')
