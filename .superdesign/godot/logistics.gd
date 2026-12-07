extends Node3D

const Factory = preload("res://vehicles.gd")
const SLOT = 36.0
const CYCLE = SLOT * 4.0
const INITIAL = [0, 1, 4, 5]
var factory = Factory.new()
var camera: Camera3D
var elapsed = 0.0
var playing = true
var bays: Array[Dictionary] = []
var status_layer: Control
var pause_button: Button

func block(size: Vector3, at: Vector3, color: String) -> MeshInstance3D:
	return factory.box(self, size, at, Color(color))

func floor_label(text: String, at: Vector3, size: int = 80) -> void:
	var label = Label3D.new()
	label.text = text
	label.font_size = size
	label.pixel_size = 0.035
	label.modulate = Color("#31516d")
	label.outline_size = 0
	label.no_depth_test = false
	label.rotation_degrees.x = -90
	label.position = at
	add_child(label)

func connection(points: Array[Vector3]) -> void:
	for i in range(points.size() - 1):
		var delta = points[i + 1] - points[i]
		var line = block(Vector3(0.055, 0.025, delta.length()), (points[i] + points[i + 1]) / 2, "#47758e")
		line.rotation.y = atan2(delta.x, delta.z)
	for point in points:
		var dot = MeshInstance3D.new()
		var geometry = CylinderMesh.new()
		geometry.top_radius = 0.2
		geometry.bottom_radius = 0.2
		geometry.height = 0.025
		dot.mesh = geometry
		dot.material_override = factory.material(Color("#47758e"))
		dot.position = point
		add_child(dot)

func rack(at: Vector3) -> void:
	for side in [-1, 1]:
		for z in [-1, 1]:
			block(Vector3(0.12, 5.6, 0.12), at + Vector3(side * 2, 2.8, z), "#294d68")
	for y in [0.3, 2.7, 5.1]:
		block(Vector3(4.2, 0.15, 2.2), at + Vector3(0, y, 0), "#eea52d")
		for x in [-1.05, 1.05]:
			block(Vector3(1.6, 1.25, 1.65), at + Vector3(x, y + 0.7, 0), "#f3b342")
			block(Vector3(0.08, 1.27, 1.67), at + Vector3(x, y + 0.7, 0), "#ffe0a0")

func worker(at: Vector3, heading: float = 0) -> void:
	var root = Node3D.new()
	root.position = at
	root.rotation.y = heading
	add_child(root)
	factory.box(root, Vector3(0.48, 0.82, 0.3), Vector3(0, 1.24, 0), Color("#f5a927"))
	for side in [-1, 1]:
		factory.box(root, Vector3(0.15, 0.8, 0.18), Vector3(side * 0.15, 0.42, 0), Color("#244465"))
		factory.box(root, Vector3(0.14, 0.68, 0.16), Vector3(side * 0.34, 1.23, 0), Color("#f5a927"))
		factory.box(root, Vector3(0.2, 0.12, 0.32), Vector3(side * 0.15, 0.06, 0.05), Color("#1c334f"))
	var head = MeshInstance3D.new()
	var geometry = SphereMesh.new()
	geometry.radius = 0.2
	geometry.height = 0.4
	head.mesh = geometry
	head.material_override = factory.material(Color("#e7ae7b"))
	head.position.y = 1.89
	root.add_child(head)
	factory.box(root, Vector3(0.46, 0.14, 0.44), Vector3(0, 2.07, 0.025), Color("#ffca45"))

func forklift(at: Vector3) -> void:
	var root = Node3D.new()
	root.position = at
	add_child(root)
	factory.box(root, Vector3(1.7, 0.95, 2.5), Vector3(0, 0.8, 0), Color("#25965c"))
	for side in [-1, 1]:
		factory.box(root, Vector3(0.13, 2.5, 0.15), Vector3(side * 0.7, 1.5, 0.7), Color("#2b4b65"))
		factory.box(root, Vector3(0.13, 3.5, 0.2), Vector3(side * 0.55, 1.8, 1.4), Color("#2b4b65"))
		factory.box(root, Vector3(0.14, 0.1, 1.8), Vector3(side * 0.55, 0.25, 2.2), Color("#e8a632"))
		for z in [-0.8, 0.7]:
			var wheel = MeshInstance3D.new()
			var geometry = CylinderMesh.new()
			geometry.top_radius = 0.35
			geometry.bottom_radius = 0.35
			geometry.height = 0.25
			wheel.mesh = geometry
			wheel.material_override = factory.material(Color("#29435c"))
			wheel.rotation.z = PI / 2
			wheel.position = Vector3(side * 0.84, 0.35, z)
			root.add_child(wheel)
	factory.box(root, Vector3(1.8, 0.12, 1.8), Vector3(0, 2.75, 0), Color("#ffbf38"))

func warehouse(at: Vector3, width: float, depth: float, height: float, color: String, bays_count: int) -> void:
	block(Vector3(width, height, depth), at + Vector3(0, height / 2, 0), color)
	block(Vector3(width + 0.4, 0.3, depth + 0.4), at + Vector3(0, height + 0.15, 0), "#d47817")
	block(Vector3(width, 0.45, 0.18), at + Vector3(0, height * 0.76, depth / 2 + 0.04), "#244a66")
	for i in range(bays_count):
		var x = (float(i) + 0.5) * width / bays_count - width / 2
		block(Vector3(width / bays_count * 0.53, height * 0.49, 0.16),
			at + Vector3(x, height * 0.245, depth / 2 + 0.12), "#efb537")
		block(Vector3(width / bays_count * 0.42, height * 0.44, 0.18),
			at + Vector3(x, height * 0.22, depth / 2 + 0.22), "#244361")
	for x in range(int(-width / 2 + 2), int(width / 2), 4):
		block(Vector3(2.3, 0.12, 0.8), at + Vector3(x, height + 0.36, 0), "#f6f7e7")
		block(Vector3(0.13, 0.4, 0.13), at + Vector3(x, height + 0.5, -depth * 0.3), "#37536a")

func build_world() -> void:
	var world = WorldEnvironment.new()
	var environment = Environment.new()
	environment.background_mode = Environment.BG_COLOR
	environment.background_color = Color.WHITE
	environment.ambient_light_source = Environment.AMBIENT_SOURCE_COLOR
	environment.ambient_light_color = Color("#e9f0ff")
	environment.ambient_light_energy = 0.55
	environment.tonemap_mode = Environment.TONE_MAPPER_LINEAR
	world.environment = environment
	add_child(world)
	var sun = DirectionalLight3D.new()
	sun.rotation_degrees = Vector3(-62, -25, 0)
	sun.light_color = Color("#fff3d9")
	sun.light_energy = 0.65
	sun.shadow_enabled = true
	sun.directional_shadow_max_distance = 140
	add_child(sun)
	block(Vector3(200, 0.1, 200), Vector3(0, -0.08, 0), "#ffffff")
	for i in range(-24, 25):
		var horizontal = block(Vector3(160, 0.012, 0.065), Vector3(0, 0.015, i * 3), "#dbe3e9")
		var vertical = block(Vector3(0.065, 0.012, 160), Vector3(i * 3, 0.016, 0), "#dbe3e9")
		horizontal.cast_shadow = GeometryInstance3D.SHADOW_CASTING_SETTING_OFF
		vertical.cast_shadow = GeometryInstance3D.SHADOW_CASTING_SETTING_OFF
	# The loading apron is connected to the one-way lane at z=14.
	warehouse(Vector3(0, 0, -9), 36, 10, 6.1, "#168354", 4)
	block(Vector3(36, 0.23, 3.2), Vector3(0, 4.65, -2.7), "#239958")
	block(Vector3(36, 0.18, 0.22), Vector3(0, 4.5, -1.15), "#f9b62e")
	for x in [-12, -4, 4, 12]:
		for side in [-1, 1]:
			block(Vector3(0.055, 0.018, 10.8), Vector3(x + side * 3.0, 0.012, 1.8), "#c9d7df")
		block(Vector3(6, 0.018, 0.06), Vector3(x, 0.012, 7.2), "#c9d7df")
	warehouse(Vector3(-27, 0, 25), 11, 7, 4.7, "#e3eaf6", 3)
	warehouse(Vector3(26, 0, 25), 11, 7, 4.6, "#e5ebf6", 3)
	rack(Vector3(-29, 0, -10))
	rack(Vector3(-29, 0, -17))
	forklift(Vector3(29, 0, 0))
	forklift(Vector3(-22, 0, 27))
	worker(Vector3(-23.5, 0, -6), 0.5)
	worker(Vector3(21, 0, 20), -0.6)
	worker(Vector3(-1, 0, 26), -0.5)
	# Container corrugations, door bars and pallet stacks mirror the reference.
	block(Vector3(5.6, 4.0, 10), Vector3(26, 2, -20), "#203d5b")
	for z in range(-24, -15):
		for side in [-1, 1]:
			block(Vector3(0.04, 3.8, 0.07), Vector3(26 + side * 2.82, 2, z), "#365772")
	for x in [24.4, 25.6, 26.4, 27.6]:
		block(Vector3(0.055, 3.8, 0.05), Vector3(x, 2, -14.96), "#8297af")
	for x in [20.5, 23.5]:
		block(Vector3(2.5, 1.7, 2.6), Vector3(x, 0.85, 1), "#f0a132")
		for side in [-1, 1]:
			block(Vector3(0.12, 1.9, 2.75), Vector3(x + side, 0.95, 1), "#ffbc50")
	floor_label("ARMAZENAGEM", Vector3(-29, 0.04, -3), 51)
	floor_label("CONTÊINER", Vector3(27, 0.04, -11), 52)
	floor_label("OFICINA", Vector3(-27, 0.04, 31.4), 59)
	floor_label("EXPEDIÇÃO", Vector3(26, 0.04, 31.4), 59)
	floor_label("GESTÃO DE FROTAS", Vector3(0, 0.04, 28), 88)
	floor_label("No pátio, na oficina e na estrada", Vector3(0, 0.04, 30.4), 36)
	floor_label("CARREGAMENTO", Vector3(25, 0.04, 6), 46)
	connection([Vector3(-23, 0.03, -8), Vector3(-20, 0.03, -8), Vector3(-20, 0.03, 9)])
	connection([Vector3(22, 0.03, -14), Vector3(20, 0.03, -14), Vector3(20, 0.03, -6)])
	connection([Vector3(-20, 0.03, 24), Vector3(-16, 0.03, 24), Vector3(-16, 0.03, 20)])
	connection([Vector3(20, 0.03, 24), Vector3(16, 0.03, 24), Vector3(16, 0.03, 20)])
	for x in [-23, 23]:
		# Arrows point toward the exit on the left, in the vehicle lane.
		block(Vector3(2.3, 0.02, 0.10), Vector3(x, 0.02, 14), "#91a9ba")
		for side in [-1, 1]:
			var arrow = block(Vector3(0.9, 0.02, 0.10), Vector3(x - 0.8, 0.02, 14 + side * 0.3), "#91a9ba")
			arrow.rotation.y = side * -0.7

func make_route(x: float) -> Dictionary:
	var curve = Curve3D.new()
	curve.bake_interval = 0.06
	curve.add_point(Vector3(x, 0, 1))
	curve.add_point(Vector3(x, 0, 6), Vector3.ZERO, Vector3(0, 0, 4.418))
	curve.add_point(Vector3(x - 8, 0, 14), Vector3(4.418, 0, 0), Vector3.ZERO)
	curve.add_point(Vector3(x - 10, 0, 14))
	var departure = curve.duplicate()
	departure.add_point(Vector3(-58, 0, 14))
	var approach = Curve3D.new()
	approach.add_point(Vector3(58, 0, 14))
	approach.add_point(Vector3(x - 10, 0, 14))
	return {"park": curve, "exit": departure, "entry": approach}

func status_panel() -> PanelContainer:
	var panel = PanelContainer.new()
	panel.mouse_filter = Control.MOUSE_FILTER_IGNORE
	var style = StyleBoxFlat.new()
	style.bg_color = Color(1, 1, 1, 0.96)
	style.border_color = Color("#d4e0e5")
	style.set_border_width_all(1)
	style.set_corner_radius_all(6)
	style.content_margin_left = 9
	style.content_margin_right = 9
	style.content_margin_top = 6
	style.content_margin_bottom = 6
	panel.add_theme_stylebox_override("panel", style)
	var stack = VBoxContainer.new()
	stack.add_theme_constant_override("separation", 3)
	panel.add_child(stack)
	var name_label = Label.new()
	name_label.name = "Model"
	name_label.add_theme_font_size_override("font_size", 12)
	name_label.add_theme_color_override("font_color", Color("#234761"))
	stack.add_child(name_label)
	var status = Label.new()
	status.name = "Status"
	status.add_theme_font_size_override("font_size", 11)
	status.add_theme_color_override("font_color", Color("#55758a"))
	stack.add_child(status)
	var progress = ProgressBar.new()
	progress.name = "Progress"
	progress.show_percentage = false
	progress.custom_minimum_size = Vector2(92, 4)
	var track = StyleBoxFlat.new()
	track.bg_color = Color("#e1e9ed")
	track.set_corner_radius_all(2)
	var fill = StyleBoxFlat.new()
	fill.bg_color = Color("#2da36a")
	fill.set_corner_radius_all(2)
	progress.add_theme_stylebox_override("background", track)
	progress.add_theme_stylebox_override("fill", fill)
	stack.add_child(progress)
	status_layer.add_child(panel)
	return panel

func _ready() -> void:
	build_world()
	camera = Camera3D.new()
	camera.projection = Camera3D.PROJECTION_ORTHOGONAL
	camera.size = 78
	camera.position = Vector3(54, 55, 65)
	add_child(camera)
	camera.look_at(Vector3(0, 0, 5))
	camera.current = true
	var ui = CanvasLayer.new()
	add_child(ui)
	status_layer = Control.new()
	status_layer.set_anchors_and_offsets_preset(Control.PRESET_FULL_RECT)
	status_layer.mouse_filter = Control.MOUSE_FILTER_IGNORE
	ui.add_child(status_layer)
	pause_button = Button.new()
	pause_button.text = "Pausar animação"
	pause_button.position = Vector2(18, 16)
	pause_button.add_theme_font_size_override("font_size", 14)
	pause_button.pressed.connect(func():
		playing = not playing
		pause_button.text = "Pausar animação" if playing else "Reproduzir animação"
	)
	status_layer.add_child(pause_button)
	for i in range(4):
		var bay = make_route(12.0 - i * 8)
		bay["index"] = i
		bay["type"] = INITIAL[i]
		bay["vehicle"] = factory.create_vehicle(INITIAL[i])
		add_child(bay.vehicle)
		bay["panel"] = status_panel()
		bays.append(bay)
	get_viewport().size_changed.connect(resize_camera)
	resize_camera()
	if OS.has_feature("web"):
		playing = not bool(JavaScriptBridge.eval("window.matchMedia('(prefers-reduced-motion: reduce)').matches"))
		pause_button.text = "Pausar animação" if playing else "Reproduzir animação"
		if bool(JavaScriptBridge.eval("new URLSearchParams(location.search).has('poster')")):
			playing = false
			pause_button.hide()
		JavaScriptBridge.eval("window.parent.postMessage({type:'fleet-godot-ready'}, window.location.origin)")
	draw(0)
	if "--verify" in OS.get_cmdline_user_args():
		verify_routes()
		get_tree().quit()

func resize_camera() -> void:
	var viewport = get_viewport().get_visible_rect().size
	camera.size = maxf(76, 110.0 * viewport.y / maxf(viewport.x, 1))

func move_along(vehicle: Node3D, curve: Curve3D, progress: float, reverse: bool) -> void:
	var fraction = smootherstep(clampf(progress, 0, 1))
	var length = curve.get_baked_length()
	var distance = (1.0 - fraction if reverse else fraction) * length
	vehicle.position = curve.sample_baked(distance, true)
	var start = curve.sample_baked(maxf(0, distance - 0.1), true)
	var finish = curve.sample_baked(minf(length, distance + 0.1), true)
	var heading = (finish - start).normalized()
	vehicle.rotation.y = atan2(heading.x, heading.z)
	var a = curve.sample_baked(maxf(0, distance - 0.4), true)
	var b = curve.sample_baked(minf(length, distance + 0.4), true)
	var previous = (vehicle.position - a).normalized()
	var following = (b - vehicle.position).normalized()
	var angle = previous.signed_angle_to(following, Vector3.UP)
	var steering = clampf(atan(angle * float(vehicle.get_meta("length")) / 0.8), -0.5, 0.5)
	for wheel: Node3D in vehicle.get_meta("wheels"):
		wheel.rotation.x = fraction * length / 0.44 * (-1 if reverse else 1)
		wheel.get_parent().rotation.y = steering if wheel.get_meta("front") else 0.0

func smootherstep(value: float) -> float:
	return value * value * value * (value * (value * 6.0 - 15.0) + 10.0)

func draw(time: float) -> void:
	for bay in bays:
		var offset = 12.0 + bay.index * SLOT
		var active = time >= offset
		var cycle = int(floor((time - offset) / CYCLE)) if active else 0
		var local = fposmod(time - offset, CYCLE) if active else 0.0
		var incoming = active and local >= 13
		var turn = cycle if incoming else cycle - 1
		var type = INITIAL[bay.index] if turn < 0 else (turn * 4 + bay.index + 2) % Factory.MODELS.size()
		if bay.type != type:
			remove_child(bay.vehicle)
			bay.vehicle.queue_free()
			bay.vehicle = factory.create_vehicle(type)
			add_child(bay.vehicle)
			bay.type = type
		var vehicle: Node3D = bay.vehicle
		vehicle.visible = not (active and local >= 12 and local < 13)
		vehicle.position = bay.park.get_point_position(0)
		vehicle.rotation.y = 0
		var status = ["Disponível", "Em vistoria", "Preparando saída", "Manutenção preventiva"][bay.index]
		var progress = clampf(time / offset, 0, 1) if not active else clampf((local - 35) / (CYCLE - 35), 0, 1)
		if active and local < 12:
			move_along(vehicle, bay.exit, local / 12, false)
			status = "Saindo"
			progress = 1
		elif active and local < 23:
			move_along(vehicle, bay.entry, (local - 13) / 10, false)
			status = "Entrando"
		elif active and local < 24:
			move_along(vehicle, bay.entry, 1, false)
			status = "Alinhando"
		elif active and local < 35:
			move_along(vehicle, bay.park, (local - 24) / 11, true)
			status = "Estacionando de ré"
		else:
			for wheel: Node3D in vehicle.get_meta("wheels"):
				wheel.get_parent().rotation.y = 0
		var panel: PanelContainer = bay.panel
		var stack = panel.get_child(0)
		stack.get_node("Model").text = Factory.MODELS[type].name
		stack.get_node("Status").text = status
		stack.get_node("Progress").value = progress * 100
		var location = vehicle.position + Vector3(0, float(vehicle.get_meta("height")) + 0.4, 0)
		var screen = camera.unproject_position(location)
		var lift = 90.0 if bay.index % 2 else 0.0
		panel.position = screen - Vector2(panel.size.x / 2, panel.size.y + lift)
		var viewport = get_viewport().get_visible_rect()
		panel.visible = vehicle.visible and viewport.grow(-12).has_point(screen)

func _process(delta: float) -> void:
	if playing and not get_tree().paused:
		elapsed += minf(delta, 0.1)
	draw(elapsed)

func verify_routes() -> void:
	for bay in bays:
		var curve: Curve3D = bay.exit
		var previous = curve.sample_baked(0)
		for i in range(1, 1001):
			var point = curve.sample_baked(curve.get_baked_length() * i / 1000.0, true)
			assert(point.x <= previous.x + 0.001, "Vehicle doubled back on the exit")
			assert(point.z >= previous.z - 0.001, "Vehicle moved behind its bay")
			previous = point
	for time in [0, 12, 17, 24, 25, 34, 35, 48, 85, 120, 180, 300, 500]:
		draw(time)
		for bay in bays:
			assert(bay.vehicle.position.is_finite())
	print("VERIFIED: four routes, 1000 samples each, 13 animation phases.")
