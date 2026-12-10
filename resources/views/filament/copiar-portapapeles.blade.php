{{--
    Copia un texto al portapapeles. La usa el botón «Copiar contraseña» del aviso de restablecer.
    Vive aquí y no en el botón porque Filament escapa dos veces los atributos de las acciones de
    un aviso y el código con comillas o && llegaría roto al navegador.
--}}
<script>
    window.copiarAlPortapapeles = function (texto, tooltip, tema) {
        const avisar = (mensaje, duracion) => tooltip(mensaje, { theme: tema, timeout: duracion });

        // `navigator.clipboard` solo existe con HTTPS o en localhost.
        const copiar = window.isSecureContext && window.navigator.clipboard
            ? window.navigator.clipboard.writeText(texto)
            : new Promise((listo, fallo) => {
                // Plan B para HTTP sin certificado.
                const campo = document.createElement('textarea');
                campo.value = texto;
                campo.setAttribute('readonly', '');
                campo.style.position = 'fixed';
                campo.style.opacity = '0';
                document.body.appendChild(campo);
                campo.select();
                const copiado = document.execCommand('copy');
                campo.remove();
                copiado ? listo() : fallo();
            });

        copiar
            .then(() => avisar('¡Copiada!', 2000))
            .catch(() => avisar('No se pudo copiar: selecciónala a mano', 4000));
    };
</script>
