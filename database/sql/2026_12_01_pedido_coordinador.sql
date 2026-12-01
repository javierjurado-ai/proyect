-- Pedido de material del coordinador (MySQL)
USE cursos_bonificados;

-- El "carrito" del coordinador es un pedido sin enviar con el estado vacío (NULL).
-- Las migraciones crearon la columna como obligatoria, así que añadir productos al carrito fallaba.
-- Si ya admitía NULL, esto no cambia nada.
ALTER TABLE peticiones_logistica
    MODIFY COLUMN estado ENUM('PENDIENTE','EN_PROCESO','ENVIADA','ENTREGADA','DEVUELTA','COMPLETADA','CANCELADA') NULL DEFAULT NULL;
