// Visualizador 3D do módulo Defeitos 3D (veio do projeto aplicativo_manutencao_3D).
// Carrega um GLB, deixa tocar/clicar numa peça e mostra o ponto do defeito.
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
import { abrirArquivo } from './arquivo3d.js';

const COR_DESTAQUE = new THREE.Color(0x39ff14); // verde neon da peça selecionada

export class Visualizador3D {
  constructor(container, { aoSelecionar, aoTocarMarcador, selecionavel = true } = {}) {
    this.container = container;
    this.aoSelecionar = aoSelecionar;
    this.aoTocarMarcador = aoTocarMarcador;
    this.selecionavel = selecionavel;
    this.meshes = [];
    this.marcadores = [];
    this.destacados = [];
    this.modelo = null;
    this.urlAtual = null;

    this.renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
    this.renderer.toneMappingExposure = 0.85;
    this.renderer.domElement.style.display = 'block';
    this.renderer.domElement.style.touchAction = 'none';
    container.appendChild(this.renderer.domElement);

    this.cena = new THREE.Scene();
    const pmrem = new THREE.PMREMGenerator(this.renderer);
    this.cena.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
    this.cena.environmentIntensity = 0.7;
    pmrem.dispose();
    this.cena.add(new THREE.HemisphereLight(0xffffff, 0x445566, 0.6));
    const sol = new THREE.DirectionalLight(0xffffff, 1.2);
    sol.position.set(5, 10, 7);
    this.cena.add(sol);

    this.camera = new THREE.PerspectiveCamera(45, 1, 0.01, 1000);
    this.camera.position.set(4, 3, 5);

    this.controles = new OrbitControls(this.camera, this.renderer.domElement);
    this.controles.enableDamping = true;

    this.raiz = new THREE.Group(); // normaliza escala/posição do modelo
    this.cena.add(this.raiz);

    this.raycaster = new THREE.Raycaster();
    this._instalarEventos();

    this.observador = new ResizeObserver(() => this._ajustarTamanho());
    this.observador.observe(container);
    this._ajustarTamanho();

    const relogio = new THREE.Clock();
    this.renderer.setAnimationLoop(() => {
      const t = relogio.getElapsedTime();
      for (const m of this.marcadores) {
        const s = 1 + 0.35 * Math.sin(t * 4);
        m.userData.anel.scale.setScalar(s);
        m.userData.anel.material.opacity = 0.6 - 0.25 * Math.sin(t * 4);
      }
      this.controles.update();
      this.renderer.render(this.cena, this.camera);
    });
  }

  destruir() {
    this.renderer.setAnimationLoop(null);
    this.observador.disconnect();
    this.controles.dispose();
    this.limpar();
    this.renderer.dispose();
    this.renderer.domElement.remove();
  }

  _ajustarTamanho() {
    const w = this.container.clientWidth || 1;
    const h = this.container.clientHeight || 1;
    this.renderer.setSize(w, h, false);
    this.renderer.domElement.style.width = '100%';
    this.renderer.domElement.style.height = '100%';
    this.camera.aspect = w / h;
    this.camera.updateProjectionMatrix();
  }

  _instalarEventos() {
    const el = this.renderer.domElement;
    let inicio = null;
    el.addEventListener('pointerdown', (e) => { inicio = { x: e.clientX, y: e.clientY }; });
    el.addEventListener('pointerup', (e) => {
      if (!inicio || !this.modelo) return;
      const moveu = Math.hypot(e.clientX - inicio.x, e.clientY - inicio.y);
      inicio = null;
      if (moveu > 6) return; // foi arrasto (girar a câmera), não toque
      if (this._tocouMarcador(e.clientX, e.clientY) || !this.selecionavel) return;
      this._selecionarEm(e.clientX, e.clientY);
    });
  }

  _mirar(cx, cy) {
    const r = this.renderer.domElement.getBoundingClientRect();
    this.raycaster.setFromCamera(new THREE.Vector2(((cx - r.left) / r.width) * 2 - 1, -((cy - r.top) / r.height) * 2 + 1), this.camera);
  }

  /** Só os marcadores de mostrarVarios têm id. O anel, maior que o ponto, facilita o toque. */
  _tocouMarcador(cx, cy) {
    const aneis = this.marcadores.filter((m) => m.userData.id != null).map((m) => m.userData.anel);
    if (!aneis.length || !this.aoTocarMarcador) return false;
    this._mirar(cx, cy);
    const id = this.raycaster.intersectObjects(aneis, false)[0]?.object.parent.userData.id;
    if (id != null) this.aoTocarMarcador(id);
    return id != null;
  }

  _selecionarEm(cx, cy) {
    this._mirar(cx, cy);
    const hit = this.raycaster.intersectObjects(this.meshes, false).find((h) => h.object.visible);
    if (!hit) return;

    const mesh = hit.object;
    const pontoModelo = this.modelo.worldToLocal(hit.point.clone());
    const pontoLocal = mesh.worldToLocal(hit.point.clone());
    const parte = mesh.userData.parte;

    this.destacarParte(parte);
    this.limparMarcadores();
    this.adicionarMarcador(pontoModelo.toArray());

    this.aoSelecionar?.({
      parte_nome: parte,
      ponto_local: pontoLocal.toArray().map(arred),
      ponto_modelo: pontoModelo.toArray().map(arred),
    });
  }

  /** `chave` só é usada em modelo protegido (ver arquivo3d.js). */
  async carregar(url, chave = null) {
    if (url === this.urlAtual && this.modelo) return;
    this.limpar();
    const arquivo = await new THREE.FileLoader().setResponseType('arraybuffer').loadAsync(url);
    const gltf = await new GLTFLoader().parseAsync(await abrirArquivo(arquivo, chave), '');
    this.urlAtual = url;
    this.modelo = gltf.scene;
    this.meshes = [];
    this.modelo.traverse((o) => {
      if (!o.isMesh) return;
      o.userData.parte = nomeDaParte(o, gltf.parser);
      this.meshes.push(o);
    });

    // Modelos sem material (ex.: gerados por IA) ficariam todos brancos:
    // aplica um cinza com leve variação por peça para distinguir as partes.
    if (!gltf.parser.json.materials?.length) {
      const paleta = [0x5b6b7c, 0x8a7a63, 0x5f7a6a, 0x7c6680, 0x4f5d73, 0x8c6a5a, 0x6e7f8f, 0x7a7f5a];
      this.meshes.forEach((m, i) => {
        m.material = new THREE.MeshStandardMaterial({ color: paleta[i % paleta.length], metalness: 0.1, roughness: 0.7 });
      });
    }

    // Normaliza: centraliza e escala para ~4 unidades
    const caixa = new THREE.Box3().setFromObject(this.modelo);
    const tam = caixa.getSize(new THREE.Vector3());
    const centro = caixa.getCenter(new THREE.Vector3());
    const escala = 4 / Math.max(tam.x, tam.y, tam.z, 1e-6);
    this.raiz.scale.setScalar(escala);
    this.raiz.position.copy(centro).multiplyScalar(-escala);
    this.raiz.add(this.modelo);
    this.tamanhoModelo = Math.max(tam.x, tam.y, tam.z);
    this.raioCena = tam.clone().multiplyScalar(escala).length() / 2;
    this.enquadrar();
  }

  /** Nomes de todas as peças do modelo carregado (sem repetir). */
  partes() {
    return [...new Set(this.meshes.map((m) => m.userData.parte))];
  }

  enquadrar() {
    const fov = THREE.MathUtils.degToRad(this.camera.fov);
    const fovMin = this.camera.aspect < 1 ? 2 * Math.atan(Math.tan(fov / 2) * this.camera.aspect) : fov;
    const dist = (this.raioCena ?? 3) / Math.sin(fovMin / 2) * 0.9;
    this.camera.position.set(1, 0.55, 1).normalize().multiplyScalar(dist);
    this.camera.near = dist / 100;
    this.camera.far = dist * 20;
    this.camera.updateProjectionMatrix();
    this.controles.target.set(0, 0, 0);
    this.controles.update();
  }

  limpar() {
    this.limparMarcadores();
    this.destacarParte(null);
    if (this.modelo) {
      this.raiz.remove(this.modelo);
      this.modelo.traverse((o) => {
        if (!o.isMesh) return;
        o.geometry?.dispose();
        (Array.isArray(o.material) ? o.material : [o.material]).forEach((m) => m?.dispose());
      });
    }
    this.modelo = null;
    this.urlAtual = null;
    this.meshes = [];
  }

  /** Destaca todas as malhas da peça (uma peça pode ter mais de uma malha). */
  destacarParte(parte, focar = false) {
    for (const mesh of this.destacados) mesh.material = mesh.userData.materialOriginal;
    this.destacados = [];
    if (!parte) return [];

    const clonar = (m) => {
      const c = m.clone();
      // Cor neon chapada e brilhante, igual em peças claras (cabine) e escuras (pneus)
      if (c.color) c.color.copy(COR_DESTAQUE);
      if ('emissive' in c) {
        c.emissive = COR_DESTAQUE.clone();
        c.emissiveIntensity = 0.45;
        c.metalness = 0;
        c.roughness = 0.5;
      }
      c.toneMapped = false; // evita que o tone mapping apague o neon
      return c;
    };
    for (const mesh of this.meshes.filter((m) => m.userData.parte === parte)) {
      mesh.userData.materialOriginal = mesh.material;
      mesh.material = Array.isArray(mesh.material) ? mesh.material.map(clonar) : clonar(mesh.material);
      this.destacados.push(mesh);
    }
    if (focar && this.destacados.length) this.focarEm(this.destacados[0]);
    return this.destacados;
  }

  /** Adiciona um marcador pulsante. `ponto` no espaço da cena do GLB. */
  adicionarMarcador(ponto, { cor = 0xdc2626, id = null, escala = 1 } = {}) {
    if (!this.modelo) return null;
    const raio = this.tamanhoModelo * 0.012 * escala;
    const grupo = new THREE.Group();
    const esfera = new THREE.Mesh(
      new THREE.SphereGeometry(raio, 24, 16),
      new THREE.MeshBasicMaterial({ color: cor, depthTest: false }),
    );
    const anel = new THREE.Mesh(
      new THREE.SphereGeometry(raio * 2.2, 24, 16),
      new THREE.MeshBasicMaterial({ color: cor, transparent: true, opacity: 0.45, depthTest: false }),
    );
    esfera.renderOrder = 999;
    anel.renderOrder = 998;
    grupo.add(anel, esfera);
    grupo.userData.anel = anel;
    grupo.userData.id = id;
    grupo.position.fromArray(ponto);
    this.modelo.add(grupo);
    this.marcadores.push(grupo);
    return grupo;
  }

  limparMarcadores() {
    for (const m of this.marcadores) {
      m.parent?.remove(m);
      m.traverse((o) => { o.geometry?.dispose(); o.material?.dispose(); });
    }
    this.marcadores = [];
  }

  /** Mostra um defeito salvo: destaca a peça e põe o marcador no ponto. */
  mostrarDefeito(d) {
    this.limparMarcadores();
    const malhas = this.destacarParte(d?.parte_nome ?? null);
    if (!d) return;

    const ponto = this._pontoDe(d, malhas[0]);
    if (ponto) this.focarEm(this.adicionarMarcador(ponto));
    else if (malhas[0]) this.focarEm(malhas[0]);
  }

  /** Marca vários defeitos de uma vez. `itens`: { id, cor, parte_nome, ponto_modelo, ponto_local }. */
  mostrarVarios(itens, escolhidoId = null) {
    this.raiz.updateMatrixWorld(true); // logo após carregar, o modelo ainda não foi posicionado na cena
    this.limparMarcadores();
    const escolhido = itens.find((d) => d.id === escolhidoId) ?? null;
    this.destacarParte(escolhido?.parte_nome ?? null);
    for (const d of itens) {
      const malha = this.meshes.find((m) => m.userData.parte === d.parte_nome);
      // Sem ponto marcado, o centro da peça.
      const ponto = this._pontoDe(d, malha) ?? (malha
        ? this.modelo.worldToLocal(new THREE.Box3().setFromObject(malha).getCenter(new THREE.Vector3())).toArray() : null);
      if (!ponto) continue;
      const marcador = this.adicionarMarcador(ponto, { cor: d.cor, id: d.id, escala: d === escolhido ? 1.5 : 1.1 });
      if (d === escolhido) this.focarEm(marcador);
    }
  }

  /** O ponto na peça vale mais que o ponto no modelo: continua certo se a peça mudar de lugar no arquivo. */
  _pontoDe(d, malha) {
    if (!malha || !d.ponto_local) return d.ponto_modelo ?? null;
    return this.modelo.worldToLocal(malha.localToWorld(new THREE.Vector3().fromArray(d.ponto_local))).toArray();
  }

  focarEm(obj) {
    if (!obj) return;
    const alvo = obj.isMesh
      ? new THREE.Box3().setFromObject(obj).getCenter(new THREE.Vector3())
      : obj.getWorldPosition(new THREE.Vector3());
    const dir = this.camera.position.clone().sub(this.controles.target).normalize();
    this.controles.target.copy(alvo);
    this.camera.position.copy(alvo).add(dir.multiplyScalar(4.5));
    this.controles.update();
  }
}

/**
 * Nome da peça igual ao que o servidor lê do GLB (BibliotecaModelos3D::nomesDasMalhas):
 * o nome do objeto (node) que tem a malha; sem nome, o da malha; sem nenhum, "peca_N".
 * O three.js troca espaços e pontos no mesh.name, por isso o nome vem do JSON original.
 */
function nomeDaParte(mesh, parser) {
  for (let o = mesh; o; o = o.parent) {
    const indice = parser.associations.get(o)?.nodes;
    if (indice === undefined) continue;
    const node = parser.json.nodes[indice] ?? {};
    const nome = String(node.name ?? parser.json.meshes?.[node.mesh]?.name ?? '').trim();
    return nome || `peca_${indice}`;
  }
  return mesh.name || 'peca';
}

function arred(n) {
  return Math.round(n * 1e5) / 1e5;
}
