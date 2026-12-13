#!/bin/bash
# RenuevaTI · Instalador para Mac con XAMPP (macOS).
#
# Cómo abrirlo: en la Terminal escribe «bash » (con un espacio), arrastra este archivo a la ventana y presiona Enter.
# (Con doble clic también funciona si el Mac lo deja: clic derecho › Abrir.)
#
# Hace lo mismo que INSTALAR.bat en Windows:
#   1. Busca XAMPP y revisa que su PHP sirva.
#   2. Enciende MySQL y Apache si están apagados (pide la contraseña del Mac: XAMPP lo exige).
#   3. Crea la base «renuevati» con los datos de demostración y copia el sitio a htdocs/renuevati.
#   4. Da permiso de escritura a storage/ y archivos/, pone al día las fechas, corre las pruebas y abre el sitio.
# Si ya hay un RenuevaTI, pregunta antes de reemplazarlo y guarda una copia de lo anterior.
# La voz natural del bot (Piper) es solo para Windows: en Mac el bot lee con las voces del sistema.
#
# Variables para casos especiales: XAMPP=/otra/ruta, BASE=nombre, CARPETA=/ruta/del/sitio, REEMPLAZAR=1, SIN_PREGUNTAS=1.

DIR="$(cd "$(dirname "$0")" && pwd)"
CONTENIDO="$DIR/contenido"
ORIGEN="$CONTENIDO/renuevati"
SQL="$CONTENIDO/renuevati.sql"
BASE="${BASE:-renuevati}"
INICIO=$(date +%s)

verde() { printf '\033[32m   [ok] %s\033[0m\n' "$1"; }
ojo() { printf '\033[33m   [!]  %s\033[0m\n' "$1"; }
titulo() { printf '\n\033[36m%s\033[0m\n' "$1"; }
pausa() { if [ -z "$SIN_PREGUNTAS" ]; then echo; read -r -p "Presiona Enter para cerrar." _; fi; }
detener() {
  printf '\n\033[31mNo se pudo terminar la instalación: %s\033[0m\n' "$1"
  [ -n "$2" ] && printf '\033[33m   %s\033[0m\n' "$2"
  echo; echo "Lo que hay que hacer en cada caso está en LEEME-COMO-INSTALAR.html, parte «Si algo no anda»."
  pausa; exit 1
}
preguntar() {  # devuelve 0 si la respuesta es sí
  [ -n "$SIN_PREGUNTAS" ] && return 1
  while true; do
    read -r -p "        $1 (s/n) " r
    case "$r" in s|S|si|SI|sí|Sí) return 0 ;; n|N|no|NO) return 1 ;; esac
  done
}

echo "=================================================="
echo "  Instalador de RenuevaTI para Mac"
echo "=================================================="
echo "Tarda menos de un minuto. No cierres esta ventana hasta que diga «Listo»."

[ -f "$ORIGEN/index.php" ] && [ -f "$SQL" ] || detener "faltan archivos del paquete." "Descomprime el .zip completo (doble clic) y abre este archivo desde la carpeta descomprimida."
case "$BASE" in *[!a-z0-9_]*|"") detener "el nombre de la base solo lleva letras minúsculas, números y guion bajo." ;; esac

# --- 1. XAMPP y PHP ---------------------------------------------------------------------------
titulo "1. Buscando XAMPP"
if [ -z "$XAMPP" ]; then
  for d in /Applications/XAMPP/xamppfiles /Applications/XAMPP /opt/lampp; do
    if [ -x "$d/bin/php" ] && [ -x "$d/bin/mysql" ]; then XAMPP="$d"; break; fi
  done
fi
[ -n "$XAMPP" ] || detener "no encontré XAMPP en /Applications/XAMPP." "Instala XAMPP para macOS con PHP 8.2 desde https://www.apachefriends.org/es/download.html (el instalador normal, no el «VM»)."
PHP="${PHP_BIN:-$XAMPP/bin/php}"
MYSQL="${MYSQL_BIN:-$XAMPP/bin/mysql}"
MYSQLDUMP="${MYSQLDUMP_BIN:-$XAMPP/bin/mysqldump}"
HTDOCS="${HTDOCS:-$XAMPP/htdocs}"
CARPETA="${CARPETA:-$HTDOCS/renuevati}"
verde "XAMPP en $XAMPP"

VERSION_PHP=$("$PHP" -r 'echo PHP_VERSION;' 2>/dev/null) || detener "el PHP de XAMPP no funciona."
"$PHP" -r 'exit(version_compare(PHP_VERSION, "8.1.0", ">=") ? 0 : 1);' || detener "este XAMPP trae PHP $VERSION_PHP y RenuevaTI necesita 8.1 o más." "Instala XAMPP 8.2 para macOS."
FALTAN=$("$PHP" -r 'echo implode(", ", array_filter(["pdo_mysql","mbstring","fileinfo","openssl","zlib","json","session","ctype"], fn($e) => !extension_loaded($e)));')
[ -z "$FALTAN" ] || detener "a este PHP le faltan extensiones: $FALTAN." "Instala XAMPP 8.2 para macOS: las trae todas."
"$PHP" -r 'exit(defined("PASSWORD_ARGON2ID") ? 0 : 1);' || ojo "Este PHP no trae Argon2id: las cuentas de prueba podrían no poder ingresar."
verde "PHP $VERSION_PHP con todo lo necesario"

# --- 2. MySQL y Apache ------------------------------------------------------------------------
titulo "2. Revisando MySQL y Apache"
mysql_ok() { MYSQL_PWD="$CLAVE" "$MYSQL" -h 127.0.0.1 -P 3306 -u root -N -e 'SELECT 1' >/dev/null 2>&1; }
mysql_q() { MYSQL_PWD="$CLAVE" "$MYSQL" -h 127.0.0.1 -P 3306 -u root --default-character-set=utf8mb4 "$@"; }
CLAVE=""
if ! mysql_ok; then
  if MYSQL_PWD="" "$MYSQL" -h 127.0.0.1 -P 3306 -u root -e 'SELECT 1' 2>&1 | grep -q 'ERROR 1045'; then
    [ -n "$SIN_PREGUNTAS" ] && detener "MySQL pide contraseña para el usuario root."
    read -r -s -p "        MySQL tiene contraseña para root. Escríbela (no se ve) y presiona Enter: " CLAVE; echo
  elif [ -x "$XAMPP/xampp" ] && [ -z "$SIN_PREGUNTAS" ]; then
    echo "        MySQL está apagado: lo enciendo (el Mac pedirá tu contraseña)..."
    sudo "$XAMPP/xampp" startmysql >/dev/null 2>&1
    for i in $(seq 1 30); do mysql_ok && break; sleep 1; done
  fi
fi
mysql_ok || detener "MySQL no responde." "Abre /Applications/XAMPP/manager-osx, pestaña «Manage Servers», y presiona «Start» en MySQL Database."
verde "MySQL encendido"

PUERTO_WEB=$(grep -E '^[[:space:]]*Listen[[:space:]]+' "$XAMPP/etc/httpd.conf" 2>/dev/null | head -1 | sed -E 's/.*[: ]([0-9]+)[[:space:]]*$/\1/')
PUERTO_WEB="${PUERTO_WEB:-80}"
if [ "$PUERTO_WEB" = "80" ]; then RAIZ_WEB="http://localhost"; else RAIZ_WEB="http://localhost:$PUERTO_WEB"; fi
apache_ok() { curl -s -o /dev/null --max-time 4 "$RAIZ_WEB/"; }
if ! apache_ok && [ -x "$XAMPP/xampp" ] && [ -z "$SIN_PREGUNTAS" ]; then
  echo "        Apache está apagado: lo enciendo..."
  sudo "$XAMPP/xampp" startapache >/dev/null 2>&1
  for i in $(seq 1 20); do apache_ok && break; sleep 1; done
fi
apache_ok || detener "Apache no responde." "Abre /Applications/XAMPP/manager-osx, pestaña «Manage Servers», y presiona «Start» en Apache Web Server."
verde "Apache encendido ($RAIZ_WEB)"

# --- 3. ¿Ya había un RenuevaTI? ------------------------------------------------------------------
TABLAS=$(mysql_q -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$BASE'")
if [ "${TABLAS:-0}" -gt 0 ] || [ -e "$CARPETA" ]; then
  titulo "   Ya hay un RenuevaTI instalado en este computador"
  [ -e "$CARPETA" ] && echo "        Carpeta: $CARPETA"
  [ "${TABLAS:-0}" -gt 0 ] && echo "        Base de datos «$BASE» con $TABLAS tablas"
  if [ -z "$REEMPLAZAR" ]; then
    preguntar "¿Lo reemplazo por esta versión? Antes guardo una copia de lo anterior" || detener "quedó como estaba: no cambié nada."
  fi
fi

# --- 4. Base de datos ------------------------------------------------------------------------------
titulo "3. Cargando la base de datos"
SELLO=$(date +%Y%m%d-%H%M%S)
if [ "${TABLAS:-0}" -gt 0 ]; then
  COPIA="$HOME/$BASE-antes-de-instalar-$SELLO.sql"
  MYSQL_PWD="$CLAVE" "$MYSQLDUMP" -h 127.0.0.1 -P 3306 -u root --default-character-set=utf8mb4 --routines --result-file="$COPIA" "$BASE" \
    || detener "no pude guardar una copia de la base anterior, así que no la toqué."
  verde "Copia de la base anterior: $COPIA"
  mysql_q -e "DROP DATABASE \`$BASE\`" || detener "no pude borrar la base anterior."
fi
mysql_q -e "CREATE DATABASE IF NOT EXISTS \`$BASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci" || detener "no pude crear la base."
mysql_q --max-allowed-packet=64M "$BASE" < "$SQL" || detener "no pude cargar la base."
CARGADAS=$(mysql_q -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$BASE'")
EQUIPOS=$(mysql_q -N -e "SELECT COUNT(*) FROM \`$BASE\`.equipo")
verde "Base «$BASE»: $CARGADAS tablas y $EQUIPOS equipos de demostración"

# --- 5. El sitio -----------------------------------------------------------------------------------
titulo "4. Copiando el sitio"
if [ -e "$CARPETA" ]; then
  mv "$CARPETA" "$CARPETA-anterior-$SELLO" || detener "no pude apartar la carpeta anterior."
  verde "La carpeta anterior quedó como $CARPETA-anterior-$SELLO"
fi
cp -R "$ORIGEN" "$CARPETA" || detener "no pude copiar el sitio." "Si dice «Permission denied», abre la Terminal y ejecuta: sudo bash \"$0\""
mkdir -p "$CARPETA/storage/logs" "$CARPETA/storage/correos" "$CARPETA/storage/respaldos" "$CARPETA/storage/voz"
# Apache (usuario «daemon» en XAMPP) tiene que poder escribir correos, fotos, PDF y registros.
chmod -R a+w "$CARPETA/storage" "$CARPETA/archivos" 2>/dev/null
xattr -dr com.apple.quarantine "$CARPETA" 2>/dev/null
CONF_BASE="$BASE" CONF_CLAVE="$CLAVE" "$PHP" -r '
  $f = $argv[1]; $s = file_get_contents($f);
  $s = preg_replace("/(\x27nombre\x27\\s*=>\\s*)\x27[^\x27]*\x27/", "\${1}\x27" . getenv("CONF_BASE") . "\x27", $s);
  $s = preg_replace("/(\x27contrasena\x27\\s*=>\\s*)\x27[^\x27]*\x27/", "\${1}\x27" . addcslashes((string) getenv("CONF_CLAVE"), "\x27\\\\") . "\x27", $s);
  file_put_contents($f, $s);' "$CARPETA/app/config/config.local.php" || detener "no pude ajustar la configuración del sitio."
verde "Sitio en $CARPETA"

# --- 6. Al día y comprobado -----------------------------------------------------------------------
titulo "5. Poniendo al día las fechas de los datos de prueba"
if "$PHP" "$CARPETA/tareas/preparar-defensa.php" >/dev/null 2>&1; then verde "Retiros, pedidos y lecturas de los sensores quedaron con fechas de hoy"; else ojo "No pude poner al día las fechas (el sitio igual funciona)."; fi

titulo "6. Revisando que todo funcione (pruebas automáticas)"
FALLAS=$("$PHP" "$CARPETA/herramientas/comprobar.php" 2>&1 | grep '^\[FALLA')
if [ -n "$FALLAS" ]; then ojo "La revisión de la instalación encontró problemas:"; echo "$FALLAS" | sed 's/^/        /'; else verde "Instalación: PHP, extensiones, configuración, base, carpetas y PDF en orden"; fi
RESUMEN=$("$PHP" "$CARPETA/pruebas/ejecutar.php" 2>&1 | grep -E 'Pasaron|FALLARON' | tail -1)
case "$RESUMEN" in Pasaron*) verde "$RESUMEN" ;; *) ojo "Pruebas: $RESUMEN" ;; esac

DIRECCION=""
case "$CARPETA" in "$HTDOCS"/*) DIRECCION="$RAIZ_WEB/${CARPETA#$HTDOCS/}/" ;; esac
if [ -n "$DIRECCION" ]; then
  if curl -s --max-time 15 "$DIRECCION" | grep -q RenuevaTI; then verde "El sitio responde en $DIRECCION"; else ojo "El sitio no respondió bien en $DIRECCION"; fi
fi

echo
printf '\033[32m==================================================\n  Listo: RenuevaTI quedó instalado (en %s segundos).\n==================================================\033[0m\n' "$(( $(date +%s) - INICIO ))"
[ -n "$DIRECCION" ] && echo "  Dirección:          $DIRECCION"
echo "  Cuentas de prueba:  CUENTAS-DE-PRUEBA.txt, junto a este instalador"
[ -n "$DIRECCION" ] && echo "  Correos de prueba:  ${DIRECCION}herramientas/correos.php"
echo "  Cómo usarlo:        GUIA-DE-USO.html, junto a este instalador"
if [ -z "$SIN_PREGUNTAS" ] && command -v open >/dev/null 2>&1; then
  [ -n "$DIRECCION" ] && open "$DIRECCION"
  [ -f "$DIR/GUIA-DE-USO.html" ] && open "$DIR/GUIA-DE-USO.html"
fi
pausa
