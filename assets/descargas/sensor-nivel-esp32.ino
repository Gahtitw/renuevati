/*
 * RenuevaTI · Sensor de llenado para un punto de acopio (ejemplo para ESP32).
 *
 * Mide la distancia desde la tapa del tacho hasta los equipos con un sensor
 * ultrasónico HC-SR04, la convierte en porcentaje de llenado y la envía a la
 * API de RenuevaTI. Después duerme 15 minutos para ahorrar batería y repite.
 *
 * Conexiones: HC-SR04 VCC -> VIN (5 V), GND -> GND, TRIG -> GPIO 5,
 * ECHO -> GPIO 18 a través de un divisor de tensión (1 kΩ y 2 kΩ), porque
 * el sensor entrega 5 V y el ESP32 acepta 3,3 V.
 *
 * Antes de cargarlo, completa la red WiFi, la dirección de la API y la llave del
 * sensor. La llave se crea en el panel: Puntos de acopio -> el punto -> Sensor de llenado.
 */
#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>

const char* RED_WIFI     = "NOMBRE_DE_LA_RED";
const char* CLAVE_WIFI   = "CLAVE_DE_LA_RED";
// En pruebas, la dirección del computador con XAMPP: "http://192.168.1.20/renuevati/api/sensor.php"
const char* API          = "https://www.renuevati.cl/api/sensor.php";
const char* LLAVE_SENSOR = "rti_s_PEGA_AQUI_LA_LLAVE";

// Certificado raíz del sitio, para comprobar que se habla con RenuevaTI y no con un impostor.
const char* CERTIFICADO_RAIZ = "-----BEGIN CERTIFICATE-----\n...\n-----END CERTIFICATE-----\n";

const int PIN_TRIG = 5;
const int PIN_ECHO = 18;
const float ALTO_TACHO_CM = 100.0;   // de la tapa al fondo, con el tacho vacío
const float MARGEN_CM = 8.0;         // distancia que queda cuando el tacho está lleno
const uint64_t MINUTOS_ENTRE_ENVIOS = 15;

// Toma 5 medidas y usa la del medio (mediana): descarta rebotes en equipos de formas irregulares.
float medirDistanciaCm() {
  float medidas[5];
  for (int i = 0; i < 5; i++) {
    digitalWrite(PIN_TRIG, LOW);
    delayMicroseconds(2);
    digitalWrite(PIN_TRIG, HIGH);
    delayMicroseconds(10);
    digitalWrite(PIN_TRIG, LOW);
    long duracion = pulseIn(PIN_ECHO, HIGH, 30000);          // espera hasta 30 ms (unos 5 m)
    medidas[i] = duracion > 0 ? duracion * 0.0343 / 2.0 : ALTO_TACHO_CM;
    delay(60);
  }
  for (int i = 0; i < 4; i++) {
    for (int j = i + 1; j < 5; j++) {
      if (medidas[j] < medidas[i]) { float t = medidas[i]; medidas[i] = medidas[j]; medidas[j] = t; }
    }
  }
  return medidas[2];
}

int nivelPorcentaje(float distanciaCm) {
  float lleno = (ALTO_TACHO_CM - distanciaCm) / (ALTO_TACHO_CM - MARGEN_CM) * 100.0;
  return constrain((int) round(lleno), 0, 100);
}

void enviarNivel(int nivel) {
  HTTPClient http;
  WiFiClientSecure clienteSeguro;
  WiFiClient cliente;
  if (String(API).startsWith("https")) {
    clienteSeguro.setCACert(CERTIFICADO_RAIZ);
    http.begin(clienteSeguro, API);
  } else {
    http.begin(cliente, API);   // solo para pruebas en la red local
  }
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Authorization", String("Bearer ") + LLAVE_SENSOR);
  int respuesta = http.POST(String("{\"nivel\": ") + nivel + "}");
  Serial.printf("Nivel %d %% -> respuesta %d\n", nivel, respuesta);
  if (respuesta > 0) {
    Serial.println(http.getString());   // incluye cuándo se estima que el punto llegará al nivel de retiro
  }
  http.end();
}

void setup() {
  Serial.begin(115200);
  pinMode(PIN_TRIG, OUTPUT);
  pinMode(PIN_ECHO, INPUT);

  WiFi.begin(RED_WIFI, CLAVE_WIFI);
  for (int i = 0; i < 40 && WiFi.status() != WL_CONNECTED; i++) {
    delay(250);
  }
  if (WiFi.status() == WL_CONNECTED) {
    enviarNivel(nivelPorcentaje(medirDistanciaCm()));
  } else {
    Serial.println("Sin WiFi: se intenta de nuevo en el próximo ciclo.");
  }
  WiFi.disconnect(true);

  esp_sleep_enable_timer_wakeup(MINUTOS_ENTRE_ENVIOS * 60ULL * 1000000ULL);
  esp_deep_sleep_start();
}

void loop() {
  // No se usa: el ESP32 despierta, mide, envía y vuelve a dormir.
}
