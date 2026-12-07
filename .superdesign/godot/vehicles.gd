extends RefCounted

const MODELS = [
	{"name": "Renault Master", "size": Vector3(2.1, 2.65, 5.9), "paint": Color("#e7edf1"), "kind": "van"},
	{"name": "Ducato", "size": Vector3(2.05, 2.5, 5.4), "paint": Color("#f5f2e8"), "kind": "van"},
	{"name": "Ford 608", "size": Vector3(2.2, 2.8, 6.0), "paint": Color("#f8af2c"), "kind": "truck"},
	{"name": "Mercedes", "size": Vector3(2.5, 3.45, 8.0), "paint": Color("#218c61"), "kind": "truck"},
	{"name": "Volvo", "size": Vector3(2.55, 3.9, 10.5), "paint": Color("#f5a52d"), "kind": "truck"},
	{"name": "Ônibus", "size": Vector3(2.55, 3.35, 10.8), "paint": Color("#f0f3ee"), "kind": "bus"}
]

var materials: Dictionary = {}

func material(color: Color) -> StandardMaterial3D:
	if not materials.has(color):
		var result = StandardMaterial3D.new()
		result.albedo_color = color
		result.roughness = 0.65
		materials[color] = result
	return materials[color]

func box(parent: Node3D, size: Vector3, at: Vector3, color: Color) -> MeshInstance3D:
	var mesh = MeshInstance3D.new()
	var geometry = BoxMesh.new()
	geometry.size = size
	mesh.mesh = geometry
	mesh.material_override = material(color)
	mesh.position = at
	parent.add_child(mesh)
	return mesh

func shell(parent: Node3D, width: float, profile: PackedVector2Array, color: Color) -> void:
	var tool = SurfaceTool.new()
	tool.begin(Mesh.PRIMITIVE_TRIANGLES)
	var triangles = Geometry2D.triangulate_polygon(profile)
	for side in [-1.0, 1.0]:
		for i in range(0, triangles.size(), 3):
			var indices = [triangles[i], triangles[i + 1], triangles[i + 2]]
			if side < 0:
				indices.reverse()
			for index in indices:
				var p = profile[index]
				tool.add_vertex(Vector3(side * width / 2, p.y, p.x))
	for i in range(profile.size()):
		var a = profile[i]
		var b = profile[(i + 1) % profile.size()]
		var vertices = [
			Vector3(-width / 2, a.y, a.x), Vector3(width / 2, a.y, a.x),
			Vector3(width / 2, b.y, b.x), Vector3(-width / 2, b.y, b.x)
		]
		for index in [0, 1, 2, 0, 2, 3]:
			tool.add_vertex(vertices[index])
	tool.generate_normals()
	var mesh = MeshInstance3D.new()
	mesh.mesh = tool.commit()
	mesh.material_override = material(color)
	# Double-sided faces keep the procedural profile robust on both renderers.
	var paint = material(color).duplicate()
	paint.cull_mode = BaseMaterial3D.CULL_DISABLED
	mesh.material_override = paint
	parent.add_child(mesh)

func create_vehicle(index: int) -> Node3D:
	var model: Dictionary = MODELS[index]
	var size: Vector3 = model.size
	var width = size.x
	var height = size.y
	var length = size.z
	var root = Node3D.new()
	root.name = model.name.replace(" ", "")
	root.set_meta("model", model.name)
	root.set_meta("height", height)
	root.set_meta("length", length)
	var wheels: Array[Node3D] = []
	var glass = Color("#203d5a")
	var paint: Color = model.paint
	box(root, Vector3(width * 0.7, 0.24, length * 0.92), Vector3(0, 0.5, 0), Color("#31445c"))
	if model.kind == "van":
		var front = length / 2
		shell(root, width, PackedVector2Array([
			Vector2(-front, 0.62), Vector2(front - 0.12, 0.62), Vector2(front, 0.92),
			Vector2(front - 0.12, 1.26), Vector2(front - 0.9, 1.55),
			Vector2(front - 1.6, height - 0.2), Vector2(front - 1.85, height),
			Vector2(-front + 0.2, height), Vector2(-front, height - 0.2)
		]), paint)
		var windshield = box(root, Vector3(width * 0.87, 0.95, 0.05),
			Vector3(0, height - 0.64, front - 1.17), glass)
		windshield.rotation.x = -0.65
		for side in [-1, 1]:
			box(root, Vector3(0.035, 0.72, 0.85), Vector3(side * (width / 2 + 0.02), height - 0.61, front - 1.7), glass)
			box(root, Vector3(0.06, 0.16, length * 0.85), Vector3(side * width / 2, 0.78, 0), Color("#45596a"))
			box(root, Vector3(0.025, height - 1.0, 0.025), Vector3(side * (width / 2 + 0.025), height / 2 + 0.2, -0.15), Color("#bcc9cf"))
			box(root, Vector3(0.04, 0.05, 0.25), Vector3(side * (width / 2 + 0.04), 1.4, 0), glass)
			if index == 1:
				for z in [-1.6, -0.5]:
					box(root, Vector3(0.035, 0.65, 0.95), Vector3(side * (width / 2 + 0.03), height - 0.6, z), glass)
		box(root, Vector3(width * 0.6, 0.26, 0.06), Vector3(0, 1.02, front + 0.01), glass)
	elif model.kind == "bus":
		shell(root, width, PackedVector2Array([
			Vector2(-length / 2, 0.65), Vector2(length / 2, 0.65),
			Vector2(length / 2, height - 0.3), Vector2(length / 2 - 0.3, height),
			Vector2(-length / 2 + 0.2, height), Vector2(-length / 2, height - 0.25)
		]), paint)
		box(root, Vector3(width * 0.91, 1.15, 0.04), Vector3(0, height - 0.85, length / 2 + 0.02), glass)
		for side in [-1, 1]:
			for z in range(-4, 5):
				box(root, Vector3(0.04, 1.03, 0.88), Vector3(side * (width / 2 + 0.02), height - 0.85, z), glass)
			box(root, Vector3(0.05, 0.32, length * 0.94), Vector3(side * (width / 2 + 0.03), 1.15, 0), Color("#218b6b"))
	else:
		var cab_length = 2.2 if index > 2 else 1.8
		var front = length / 2
		var sill = 1.55 if index == 2 else 1.95
		box(root, Vector3(width, height - 0.9, length - cab_length - 0.2),
			Vector3(0, (height + 0.9) / 2, -cab_length / 2), Color("#eef0f6") if index != 4 else Color("#243e60"))
		shell(root, width * 0.96, PackedVector2Array([
			Vector2(front - cab_length, 0.65), Vector2(front, 0.65),
			Vector2(front, sill), Vector2(front - 0.3, sill + 0.95),
			Vector2(front - cab_length + 0.12, sill + 0.95)
		]), paint)
		var windshield = box(root, Vector3(width * 0.84, 0.66, 0.04), Vector3(0, sill + 0.45, front - 0.15), glass)
		windshield.rotation.x = -0.3
		box(root, Vector3(width * 0.65, 0.4, 0.04), Vector3(0, 1.22, front + 0.02), glass)
		for y in [1.10, 1.23, 1.36]:
			box(root, Vector3(width * 0.54, 0.025, 0.02), Vector3(0, y, front + 0.05), Color("#b1c0cb"))
		for side in [-1, 1]:
			box(root, Vector3(0.03, 0.65, cab_length * 0.52), Vector3(side * width * 0.485, sill + 0.45, front - cab_length * 0.55), glass)
			for z in range(1, int((length - cab_length) / 0.4)):
				box(root, Vector3(0.025, height - 1.2, 0.03),
					Vector3(side * width * 0.502, (height + 0.95) / 2, -length / 2 + z * 0.4), Color("#99aaba"))
	for side in [-1, 1]:
		box(root, Vector3(0.24, 0.18, 0.06), Vector3(side * width * 0.35, 0.97, length / 2 + 0.025), Color("#fff1ba"))
		box(root, Vector3(0.2, 0.17, 0.055), Vector3(side * width * 0.35, 0.93, -length / 2 - 0.03), Color("#d85142"))
		box(root, Vector3(0.19, 0.26, 0.17), Vector3(side * width * 0.57, height - 0.92, length * 0.32), glass)
	var axles = [-0.31, 0.31] if index != 4 else [-0.34, -0.22, 0.32]
	for axle in axles:
		for side in [-1, 1]:
			var steering = Node3D.new()
			steering.position = Vector3(side * width * 0.48, 0.44, length * axle)
			root.add_child(steering)
			var wheel = Node3D.new()
			steering.add_child(wheel)
			wheel.set_meta("front", axle > 0)
			for part in [Vector3(0.44, 0.29, 0), Vector3(0.23, 0.305, 1)]:
				var mesh = MeshInstance3D.new()
				var cylinder = CylinderMesh.new()
				cylinder.top_radius = part.x
				cylinder.bottom_radius = part.x
				cylinder.height = part.y
				cylinder.radial_segments = 20
				mesh.mesh = cylinder
				mesh.rotation.z = PI / 2
				mesh.material_override = material(Color("#26384b") if part.z == 0 else Color("#b6c7d1"))
				wheel.add_child(mesh)
			wheels.append(wheel)
	root.set_meta("wheels", wheels)
	return root
