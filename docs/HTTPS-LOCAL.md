# Conexión segura en la red local

Abre **https://192.168.2.102** mientras el equipo servidor y el teléfono estén en la misma red. El servicio HTTPS debe estar encendido y Laravel debe seguir funcionando en el puerto 8000. El puerto 8000 es el acceso de desarrollo; para utilizar la cámara del navegador utiliza la dirección HTTPS.

## Preparar Android una sola vez

1. Descarga [certificado-local.cer](http://192.168.2.102:8000/certificado-local.cer) en el teléfono.
2. En Ajustes, busca «Instalar certificado». Entra en la opción de **certificado CA** o «Autoridad de certificación», normalmente dentro de Seguridad → Cifrado y credenciales. El nombre cambia según el fabricante. Instala el archivo descargado; Android puede solicitar el PIN del teléfono.
3. Cierra y vuelve a abrir Chrome. Abre **https://192.168.2.102** y permite la cámara cuando se solicite.

El certificado corresponde a este servidor local. No basta con saltarse la advertencia de Chrome. Instala únicamente el certificado de este equipo; el comando de instalación muestra su huella SHA-256 para comprobarlo. No compartas las claves privadas de `.tools/https`.

## Encender y apagar HTTPS

Desde la carpeta del proyecto:

```powershell
.\scripts\https.cmd -Accion Iniciar
.\scripts\https.cmd -Accion Detener
```

La instalación inicial ya se realizó. Si cambia la IP del equipo o vence el certificado del servidor (365 días), detén HTTPS y ejecuta:

```powershell
.\scripts\https.cmd -Accion Instalar -Direccion 192.168.2.102
```

Ese comando conserva la autoridad local existente, renueva el certificado del servidor, actualiza `APP_URL` e inicia HTTPS. No hace falta reinstalar la autoridad en los teléfonos mientras se conserve. Conviene reservar la IP del equipo en el router para que no cambie.

Las claves quedan restringidas al usuario de Windows que instaló HTTPS y a SYSTEM. El certificado de confianza se instala en ese usuario de Windows; otros equipos y teléfonos deben instalar el certificado público por separado. El inicio es manual con el comando anterior y no reemplaza el Apache general de XAMPP. Si se activa ese Apache, puede competir por los puertos 80 y 443.

Un firewall habilitado debe permitir TCP 443 desde la red local. No es necesario publicar la aplicación en Internet. Para usar un certificado reconocido automáticamente en todos los teléfonos se necesita un dominio y validar su control con una autoridad pública.
