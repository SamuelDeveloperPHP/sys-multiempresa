// Arquivo de modelo 3D protegido (comprado: a licença proíbe entregar o GLB aberto).
// Formato, gravado por BibliotecaModelos3D::cifrar:
//   "SM3D" + versão (1 byte) + IV (12) + GLB em AES-256-GCM (com a etiqueta de 16 no fim)
// Isto dificulta a cópia; não a torna impossível: quem usa o visualizador recebe a chave.
const MARCA = [0x53, 0x4d, 0x33, 0x44]; // "SM3D"
const VERSAO = 1;
const INICIO_IV = 5;
const INICIO_DADOS = 17;

export function ehProtegido(arquivo) {
  const b = new Uint8Array(arquivo, 0, Math.min(4, arquivo.byteLength));
  return MARCA.every((v, i) => b[i] === v);
}

/** Transforma a chave (base64) numa CryptoKey que não pode ser lida de volta. */
export async function importarChave(base64) {
  // O navegador só libera a criptografia em HTTPS ou localhost.
  if (!globalThis.crypto?.subtle) throw new Error('O modelo protegido só abre em conexão segura (HTTPS).');
  const bytes = Uint8Array.from(atob(base64), (c) => c.charCodeAt(0));
  return crypto.subtle.importKey('raw', bytes, 'AES-GCM', false, ['decrypt']);
}

/**
 * Devolve o GLB pronto para ler. Modelo comum passa direto.
 * `chave`: CryptoKey (guardada no aparelho) ou endereço que devolve { chave }.
 */
export async function abrirArquivo(arquivo, chave) {
  if (!ehProtegido(arquivo)) return arquivo;
  if (new Uint8Array(arquivo, 4, 1)[0] !== VERSAO) throw new Error('Formato de modelo protegido desconhecido.');
  if (!chave) throw new Error('Falta a chave do modelo protegido.');

  const k = typeof chave === 'string' ? await importarChave(await buscarChave(chave)) : chave;
  return crypto.subtle.decrypt(
    { name: 'AES-GCM', iv: new Uint8Array(arquivo, INICIO_IV, INICIO_DADOS - INICIO_IV) },
    k,
    new Uint8Array(arquivo, INICIO_DADOS),
  );
}

async function buscarChave(url) {
  const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
  if (!r.ok) throw new Error(`A chave do modelo não foi liberada (${r.status}).`);
  return (await r.json()).chave;
}
