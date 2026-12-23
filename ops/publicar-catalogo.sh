set -euo pipefail
umask 077
dir=$(mktemp -d "$HOME/poloni-catalogo-XXXXXXXX")
echo "Backup $dir"
cd "$dir"
mkdir old
tr -d '\r' | base64 -d | tar xzf -
p=/var/www/glpi/plugins/poloniitsm
files=(public/js/poloni-categories-v1.js public/js/poloni-self-v7.js src/Controller/MeusRelatoriosController.php src/Controller/NovoChamadoController.php poloni-self.php)
for f in "${files[@]}"; do
  chmod 644 "$f"
  if [[ "$f" == *.php ]]; then docker exec -i glpi php -l < "$f"; fi
  if docker exec glpi test -f "$p/$f"; then docker cp "glpi:$p/$f" "old/$(basename "$f")"; fi
done
grep -Eq 'poloni-self-v[67].js' old/poloni-self.php
tmp=$(docker exec -u www-data glpi mktemp -d)
trap 'docker exec -u www-data glpi rm -f "$tmp/catalogo.json" "$tmp/catalogo.php"; docker exec -u www-data glpi rmdir "$tmp"' EXIT
for f in catalogo.php catalogo.json; do docker exec -i -u www-data glpi sh -c 'cat > "$1"' sh "$tmp/$f" < "$f"; done
run_catalog(){
 docker exec -u www-data -e CAT_FILE="$tmp/catalogo.json" -e CAT_MODE="$1" -e CAT_HASH="${hash:-}" glpi php "$tmp/catalogo.php"
}
run_catalog backup > antes.json
python3 -c 'import json; d=json.load(open("antes.json"));assert d["roles"] and d["categories"]'
hash=$(sha256sum antes.json | cut -d' ' -f1)
rollback(){
  trap - ERR
  set +e
  for f in "${files[@]}"; do
    b="old/$(basename "$f")"
    if test -f "$b"; then docker cp "$b" "glpi:$p/$f"; else docker exec glpi rm -f "$p/$f"; fi
  done
  docker exec -u www-data glpi php bin/console cache:clear --no-interaction
  echo ROLLBACK_FILES
  exit 1
}
trap rollback ERR
for f in "${files[@]}"; do
  docker cp "$f" "glpi:$p/$f.next"
  docker exec glpi mv "$p/$f.next" "$p/$f"
  docker exec glpi cat "$p/$f" | cmp "$f" -
done
docker exec -u www-data glpi php bin/console cache:clear --no-interaction
run_catalog apply
trap - ERR
docker exec -u www-data glpi php bin/console cache:clear --no-interaction
run_catalog backup > depois.json
docker exec -i -u www-data glpi php <<'PHP'
<?php
require 'vendor/autoload.php';
$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();
global $DB;
foreach ($DB->request(['FROM'=>'glpi_entities']) as $ent) {
 if ((int)Entity::getUsedConfig('auto_assign_mode',(int)$ent['id'])!==2) throw new RuntimeException('Modo divergente');
}
echo "HERANCA_OK\n";
PHP
curl -fsS --max-time 12 -o /dev/null -w 'GLPI HTTP %{http_code}\n' http://127.0.0.1:8080/
echo FIM_CATALOGO
