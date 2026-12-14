# Integración del verificador Newland NQuire 200/202

## Arquitectura

- La aplicación web en Hostinger expone `POST /api/nquire/price`, protegido con `NQUIRE_API_TOKEN`.
- Un puente PHP CLI, instalado en una PC siempre encendida del local, recibe escaneos TCP del NQuire y consulta ese endpoint por HTTPS.
- El puente devuelve al display los comandos ESC documentados en el apéndice C del manual.
- El VPS de DonWeb puede ejecutar el mismo puente si fuera necesario, pero para el primer despliegue conviene usar una PC de la LAN: el NQuire no necesita ser accesible desde Internet.

## Preparar Hostinger

1. Definir `NQUIRE_API_TOKEN` en el `.env` de producción con una clave aleatoria larga y privada.
2. Desplegar la aplicación con la ruta `POST /api/nquire/price`.
3. El endpoint busca primero una coincidencia exacta en `gustos.codscan` y luego en `producto.codbarra` cuando esa columna existe. Devuelve el precio minorista (`producto.precio` más IVA) y el nombre de la variante.

## Preparar la PC puente

1. Instalar PHP CLI 8.x y copiar el repositorio de la aplicación a la PC.
2. En un `.env` local, configurar:

   ```dotenv
   NQUIRE_API_URL=https://<dominio-del-sitio>/api/nquire/price
   NQUIRE_API_TOKEN=<el-mismo-token-configurado-en-Hostinger>
   NQUIRE_LISTEN_ADDRESS=0.0.0.0:9101
   ```

3. Ejecutar para probar:

   ```bash
   php tools/nquire/server.php
   ```

4. Permitir TCP entrante al puerto `9101` en el firewall de la PC, restringido a la red privada del local. Configurar la PC con IP fija o reserva DHCP.
5. En el panel del NQuire, configurar modo **TCP client**, IP remota de la PC puente y puerto `9101`. El dispositivo debe estar en la misma LAN. El delimitador de scan puede quedar en `CR`, `LF` o ambos.
6. Dejar el proceso ejecutándose al iniciar la PC (por ejemplo, como servicio del sistema operativo).

El puente soporta el identificador de simbología por defecto y los terminadores CR/LF. Como alternativa, se puede desactivar el barcode ID en la configuración del scanner del NQuire.

## Verificación inicial

- Escanear un barcode que exista en `gustos.codscan` o `producto.codbarra`.
- El display debe mostrar descripción/variante y precio minorista con IVA.
- Un código desconocido muestra “Producto no encontrado”.
- Si el equipo no conecta, comprobar que ambos están en la misma LAN, que el NQuire apunta a la IP correcta y que el firewall permite TCP `9101`.

No configurar el equipo para exponer su interfaz de administración ni el puerto TCP del puente a Internet.
