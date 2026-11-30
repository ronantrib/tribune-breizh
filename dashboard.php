<?php
/*
 * Tribune Breizh · dashboard de suivi du contenu (interne, protégé par mot de passe).
 * Toute la logique est dans bot/dashboard.php (jamais servi directement : voir .htaccess).
 * Identification : voir le commentaire en tête de bot/dashboard.php (~/dashboard/auth.json).
 */
require_once __DIR__ . '/bot/dashboard.php';
tb_dashboard_render();
