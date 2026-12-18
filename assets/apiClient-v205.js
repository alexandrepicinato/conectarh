/** Resolve o endpoint pela localização deste módulo, sem depender da URL aberta ou de <base>. */
export function endpointFor(moduleUrl) {
  return new URL('../planora-api.php', moduleUrl);
}

export class ApiError extends Error {
  constructor(message, status = 0) { super(message); this.name = 'ApiError'; this.status = status; }
}

export function createApiClient(moduleUrl, fetchImpl = (...args) => fetch(...args)) {
  const endpoint = endpointFor(moduleUrl);
  return async function request(route, options = {}) {
    const url = new URL(endpoint);
    url.searchParams.set('r', route);
    for (const [key, value] of Object.entries(options.query || {})) if (value != null && key !== 'r') url.searchParams.set(key, String(value));
    const method = options.method || (options.body !== undefined || options.formData ? 'POST' : 'GET');
    const init = { method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (method === 'POST') {
      if(!options.formData) init.headers['Content-Type'] = 'application/json';
      init.headers['X-PrazObra-Request'] = '1';
      init.body = options.formData || JSON.stringify(options.body ?? {});
    }
    let response;
    try { response = await fetchImpl(url.href, init); }
    catch { throw new ApiError('Não foi possível acessar a API em ' + endpoint.pathname + '. Confira a conexão e o endereço da hospedagem.'); }
    const raw = await response.text();
    const type = (response.headers.get('content-type') || '').toLowerCase().split(';')[0].trim();
    if (!/^application\/(?:[a-z0-9.+-]+\+)?json$/.test(type)) {
      let message;
      if (/^\s*<\?php/i.test(raw)) message = 'A hospedagem não executou o PHP. Ative o PHP no domínio e use hospedagem com suporte a PHP e MySQL.';
      else if (response.status === 404) message = 'API não encontrada em ' + endpoint.pathname + '. Envie planora-api.php e a pasta api/ na mesma pasta do index.html.';
      else message = 'O servidor devolveu HTML ou outro conteúdo em ' + endpoint.pathname + ' (HTTP ' + response.status + '), em vez de JSON. Confira o .htaccess e a execução do PHP. Abra verificar-api.php para diagnosticar.';
      throw new ApiError(message, response.status);
    }
    let data;
    try { data = JSON.parse(raw); }
    catch { throw new ApiError('A API em ' + endpoint.pathname + ' devolveu JSON inválido (HTTP ' + response.status + '). Confira os registros de erros do PHP.', response.status); }
    if (!response.ok) throw new ApiError(data && data.erro || 'Erro HTTP ' + response.status + ' na API.', response.status);
    return data;
  };
}

export const request = createApiClient(import.meta.url);
