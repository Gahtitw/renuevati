@echo off
rem RenuevaTI - Instalador. Doble clic aqui para instalar RenuevaTI en este computador (Windows con XAMPP).
rem Hace todo el archivo contenido\instalar.ps1; lo que hace esta explicado al inicio de ese archivo.
chcp 65001 >nul
title Instalador de RenuevaTI
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0contenido\instalar.ps1" %*
