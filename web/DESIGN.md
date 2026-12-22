# Aether Radar · A la vista

La pregunta «¿Lo compro o espero?» se lee en dos tiempos, como un diálogo en un cartel impreso. Una etiqueta naranja con prismáticos hace guardia. Cuando coinciden el buen precio y el dinero, aparece un billete azul con el importe en el talón. Se reconoce de lejos, incluso si la tienda no ofrece una foto.

**Tinta y papel.** De día, papel crema #fbf8ee, tinta #171f33, azul de imprenta #2445ce y naranja #ff7849. De noche, fondo #121726, texto #faf5e8, azul claro #a3b6ff y mandarina #ff986f. El billete de compra conserva el azul intenso y las letras crema en ambos temas. Reservamos el naranja vivo para ilustración y trazos. Los avisos llevan texto en óxido #943817 o melocotón #ffaf8a.

**Letra.** Bricolage Grotesque gruesa, con espaciado natural y un ligero margen entre letras. En titulares y precios fijamos el tamaño óptico en 32. Fraunces en cursiva para la duda y la respuesta. DM Sans para leer motivos, navegar y escribir. Cifras tabulares donde se comparan importes. El euro viaja siempre con su cifra.

**Composición.** Una hoja de hasta 1160 px con márgenes fluidos. Portada a dos mitades con tres viñetas al pie. Dentro, una columna de billetes y luego una lista pautada. En la ficha se abre el billete para leer la decisión y el motivo junto al precio. Si conviene esperar, la tinta azul se aclara y la acción principal es apuntar un precio. Dos acciones a la vista; descartar y borrar, al pie. La mascota cambia de postura con la respuesta: mira, espera con el reloj, enseña la cartera vacía, toma nota o se encoge de hombros. La foto puede ocupar su lugar. En móvil el talón pasa debajo y la navegación baja al pulgar.

**Historial.** Una línea de precio y otra de objetivo, con su rótulo. Nada más: ni rayados, ni puntos, ni leyenda. El último precio llega hasta hoy en un trazo más claro. La guía vertical solo aparece al tocar. El mínimo y lo habitual se cuentan en una frase. Con una sola lectura no hay gráfica. Usamos marcas redondas y un rango de al menos el 10 % del precio central o 4 €.

**Movimiento.** Cada animación cuenta algo y dura menos de medio segundo; la gráfica se toma tres cuartos en dibujarse y el cambio de tema, algo más de un segundo. El vale de la lista crece hasta ser la ficha y vuelve a su sitio al cerrarla. El subrayado del veredicto se traza, el sello de «Comprado» cae y el precio nuevo sube. La lista entra escalonada una sola vez por sesión. El tema cambia mirando por los prismáticos: las dos lentes se abren desde el botón hasta llenar la pantalla. Nada se mueve en bucle salvo la espera. En JavaScript, las duraciones pasan por `ms()` de `lib/motion.ts` para respetar el movimiento reducido.

**Cerrados.** Lo comprado o descartado cambia la mascota por un sello de caucho y enseña solo lo que aún importa: cuánto pagaste, cuándo y el historial. Sin rebajas, objetivo ni hucha.

**Respuestas.** Guardar, comprar, descartar o borrar se confirma con un aviso breve al pie. Mientras llegan los datos, su hueco ya está dibujado. El buscador aparece a partir de nueve productos.

**Firma.** Los oculares, el puente naranja y las dos lentes identifican los prismáticos incluso a 24 px. Un ajuste de las lentes de la mascota, la flecha del talón y la guía de lectura dan vida al papel. Sin movimiento automático si se pide reducirlo.
