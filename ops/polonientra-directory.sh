#!/bin/bash
set -euo pipefail
# Keep the directory token in the intranet service. Only export public staff fields.
docker exec -i -w /app intranet-api node --input-type=module - <<'NODE' |
import { getClientCredentialsToken } from './dist/services/microsoftTokenClient.js';
try {
  const env = process.env;
  if (env.MS_TENANT_ID !== 'aff099d6-aacb-49e7-9ba5-dd498a1d6fe2') throw Error();
  const token = await getClientCredentialsToken({
    tenantId: env.MS_TENANT_ID, clientId: env.MS_ADMIN_CLIENT_ID,
    clientSecret: env.MS_ADMIN_CLIENT_SECRET
  });
  const base = 'https://graph.microsoft.com/v1.0/users?';
  let url = base + '$select=id,displayName,mail,userPrincipalName,accountEnabled,userType&$top=999';
  const rows = [];
  for (let page=0;url;page++) {
    if (page>=100 || !url.startsWith(base)) throw Error();
    const response = await fetch(url,{redirect:'error',signal:AbortSignal.timeout(15000),
      headers:{Authorization:'Bearer '+token}});
    if (!response.ok) throw Error();
    const data = await response.json();
    for (const u of data.value) {
      const login = (u.userPrincipalName || '').toLowerCase();
      const email = (u.mail || login).toLowerCase();
      if (u.accountEnabled===true && u.userType==='Member'
        && [login,email].every(x=>x.endsWith('@trpoloni.com.br'))) {
        rows.push({oid:u.id,email,login,label:u.displayName});
      }
    }
    url = data['@odata.nextLink'];
  }
  if (!rows.length) throw Error();
  console.log(JSON.stringify(rows.sort((a,b)=>a.login.localeCompare(b.login))));
} catch { console.error('Falha ao consultar o diretório Microsoft.');process.exitCode=1; }
NODE
docker exec -i -u www-data glpi php -r '
$dir="/var/glpi/config/";
$data=stream_get_contents(STDIN);
$rows=json_decode($data,true,8,JSON_THROW_ON_ERROR);
if (!is_array($rows) || !$rows) {exit(1);}
umask(0077);
$file=tempnam($dir,".directory");
if(file_put_contents($file,$data)!==strlen($data) || !rename($file,$dir."polonientra-users.json")) {exit(1);}
echo count($rows)." users\n";'
