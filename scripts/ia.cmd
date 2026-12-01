@echo off
setlocal
rem Enable the Vulkan backend for AMD GPUs. Ollama selects the layers that fit.
set "OLLAMA_VULKAN=1"
set "OLLAMA_IGPU_ENABLE=1"
set "OLLAMA_HOST=127.0.0.1:11434"
"%LOCALAPPDATA%\Programs\Ollama\ollama.exe" serve
exit /b %errorlevel%
