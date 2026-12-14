<?php

test('los paneles de inicio de sesion responden correctamente', function () {
    $this->get('/admin/login')->assertStatus(200);
    $this->get('/portal/login')->assertStatus(200);
    $this->get('/tbprofesor/login')->assertStatus(200);
});
