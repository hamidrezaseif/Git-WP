const SITE_BASE = "https://karajkilid.ir/wp-json/wpgc/v1/remote";

const TOOLS = [
  { name: "site_status", description: "Read the live WordPress Remote Agent status and connectivity.", inputSchema: { type: "object", properties: {}, additionalProperties: false } },
  { name: "site_diagnostics", description: "Read WordPress diagnostics. Select site, health, or cron.", inputSchema: { type: "object", properties: { kind: { type: "string", enum: ["site","health","cron"] } }, required: ["kind"], additionalProperties: false } },
  { name: "site_inventory", description: "Read installed plugin inventory, theme inventory, or the remote management audit log.", inputSchema: { type: "object", properties: { kind: { type: "string", enum: ["plugins","themes","audit"] } }, required: ["kind"], additionalProperties: false } },
  { name: "plugin_action", description: "Install, activate, deactivate, update, or delete a WordPress.org plugin. For install, slug is the WordPress.org slug; for other actions use the plugin basename, e.g. hello-dolly/hello.php.", inputSchema: { type: "object", properties: { action: { type: "string", enum: ["plugin_install","plugin_activate","plugin_deactivate","plugin_update","plugin_delete"] }, slug: { type: "string" } }, required: ["action","slug"], additionalProperties: false } },
  { name: "theme_action", description: "Install, activate, update, or delete a WordPress.org theme. For install use its WordPress.org slug; otherwise use the theme stylesheet slug.", inputSchema: { type: "object", properties: { action: { type: "string", enum: ["theme_install","theme_activate","theme_update","theme_delete"] }, slug: { type: "string" } }, required: ["action","slug"], additionalProperties: false } },
  { name: "write_site_file", description: "Create or update a text file under wp-content/plugins/ or wp-content/themes/. Existing files are backed up before replacement. Use expected_sha256 when editing an existing file to prevent overwriting concurrent changes. Never use this to alter WordPress core or configuration files.", inputSchema: { type: "object", properties: { path: { type: "string" }, content: { type: "string" }, expected_sha256: { type: "string" } }, required: ["path","content"], additionalProperties: false } }
];

function json(data, status=200, headers={}) {
  return new Response(JSON.stringify(data), { status, headers: { "content-type": "application/json", "cache-control": "no-store", ...headers } });
}
function rpcError(id, code, message) {
  return json({ jsonrpc: "2.0", id, error: { code, message } });
}
async function wpRequest(env, endpoint, method="GET", body) {
  if (!env.WPGC_REMOTE_KEY || env.WPGC_REMOTE_KEY.length < 32) throw new Error("Bridge is not configured: add WPGC_REMOTE_KEY as a Worker secret.");
  const timestamp = String(Math.floor(Date.now()/1000));
  const nonceBytes = crypto.getRandomValues(new Uint8Array(18));
  const nonce = Array.from(nonceBytes, b => b.toString(16).padStart(2,"0")).join("");
  const headers = {
    "X-WPGC-Key": env.WPGC_REMOTE_KEY,
    "X-WPGC-Timestamp": timestamp,
    "X-WPGC-Nonce": nonce,
    "Accept": "application/json"
  };
  if (body !== undefined) headers["Content-Type"] = "application/json";
  const response = await fetch(SITE_BASE + endpoint, {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
    signal: AbortSignal.timeout(25000)
  });
  const raw = await response.text();
  let parsed;
  try { parsed = JSON.parse(raw); } catch { parsed = { raw: raw.slice(0,2000) }; }
  if (!response.ok) {
    const message = parsed?.message || parsed?.error || parsed?.raw || ("WordPress returned HTTP " + response.status);
    throw new Error("WordPress API " + response.status + ": " + String(message));
  }
  return parsed;
}
async function callTool(env, name, args) {
  if (name === "site_status") return await wpRequest(env, "/status");
  if (name === "site_diagnostics") {
    const paths = {site:"/site",health:"/health",cron:"/cron"};
    if (!paths[args.kind]) throw new Error("Invalid diagnostics kind.");
    return await wpRequest(env, paths[args.kind]);
  }
  if (name === "site_inventory") {
    const paths = {plugins:"/manage/plugins",themes:"/manage/themes",audit:"/manage/audit"};
    if (!paths[args.kind]) throw new Error("Invalid inventory kind.");
    return await wpRequest(env, paths[args.kind]);
  }
  if (name === "plugin_action" || name === "theme_action") {
    const allowed = name === "plugin_action"
      ? ["plugin_install","plugin_activate","plugin_deactivate","plugin_update","plugin_delete"]
      : ["theme_install","theme_activate","theme_update","theme_delete"];
    if (!allowed.includes(args.action) || typeof args.slug !== "string" || !args.slug.trim()) throw new Error("Invalid action or target.");
    return await wpRequest(env, "/execute", "POST", { action: args.action, slug: args.slug });
  }
  if (name === "write_site_file") {
    if (typeof args.path !== "string" || typeof args.content !== "string") throw new Error("path and content are required.");
    if (!/^wp-content\/(plugins|themes)\/[A-Za-z0-9._/-]+$/.test(args.path) || args.path.includes("..") || args.path.startsWith("/")) throw new Error("File path is outside the permitted plugin/theme directories.");
    if (new TextEncoder().encode(args.content).byteLength > 1048576) throw new Error("File content exceeds the 1 MB limit.");
    const body = { path: args.path, content: args.content };
    if (args.expected_sha256) body.expected_sha256 = args.expected_sha256;
    return await wpRequest(env, "/file", "POST", body);
  }
  throw new Error("Unknown tool.");
}
async function handle(request, env) {
  const url = new URL(request.url);
  if (request.method === "GET" && url.pathname === "/health") {
    return json({ok:true,service:"wpgc-mcp-bridge",version:"0.1.0",configured:{mcp_auth:!!env.MCP_BEARER_TOKEN,wordpress_remote_key:!!env.WPGC_REMOTE_KEY}});
  }
  if (request.method === "OPTIONS") return new Response(null, {status:204, headers: {"access-control-allow-origin":"*", "access-control-allow-methods":"POST, OPTIONS", "access-control-allow-headers":"authorization, content-type, mcp-session-id, mcp-protocol-version"}});
  if (request.method !== "POST") return json({error:"Use MCP Streamable HTTP POST."},405,{"allow":"POST, OPTIONS"});
  const auth = request.headers.get("authorization") || "";
  if (!env.MCP_BEARER_TOKEN || auth !== "Bearer " + env.MCP_BEARER_TOKEN) return json({error:"Unauthorized"},401,{"www-authenticate":"Bearer"});
  let message;
  try { message = await request.json(); } catch { return rpcError(null,-32700,"Parse error"); }
  if (!message || message.jsonrpc !== "2.0" || typeof message.method !== "string") return rpcError(message?.id ?? null,-32600,"Invalid Request");
  const id = Object.prototype.hasOwnProperty.call(message,"id") ? message.id : null;
  if (message.method === "notifications/initialized" || message.method === "notifications/cancelled") return new Response(null,{status:202});
  if (message.method === "initialize") {
    return json({jsonrpc:"2.0",id,result:{protocolVersion:"2025-03-26",capabilities:{tools:{}},serverInfo:{name:"wpgc-mcp-bridge",version:"0.1.0"}}});
  }
  if (message.method === "ping") return json({jsonrpc:"2.0",id,result:{}});
  if (message.method === "tools/list") return json({jsonrpc:"2.0",id,result:{tools:TOOLS}});
  if (message.method === "tools/call") {
    const params = message.params || {};
    try {
      const result = await callTool(env, params.name, params.arguments || {});
      return json({jsonrpc:"2.0",id,result:{content:[{type:"text",text:JSON.stringify(result)}],structuredContent:result,isError:false}});
    } catch (error) {
      return json({jsonrpc:"2.0",id,result:{content:[{type:"text",text:String(error?.message || error)}],isError:true}});
    }
  }
  return rpcError(id,-32601,"Method not found");
}
export default { fetch(request, env) { return handle(request, env); } };
