# SuperaHome

Dashboard de casa inteligente (web + app no celular, como PWA) que se conecta às nuvens dos fabricantes de hubs Zigbee (Tuya, SmartThings, Aqara, eWeLink…).

- **Servidor:** PHP 8.3 + MySQL, hospedado na Locaweb (Windows/IIS)
- **Publicação:** automática via GitHub Actions → FTP a cada push na branch `main`

## Estrutura

```
index.php              rotas (páginas e API)
web.config             regras do IIS (URLs amigáveis e bloqueio de pastas internas)
manifest.webmanifest   instalação como app no celular (PWA)
app/                   código: autenticação, banco, conectores de hubs, telas
app/connectors/        um conector por marca de hub (hoje: demonstração)
assets/                CSS, JavaScript e ícone
config/                configuração (config.local.php é gerado no deploy)
database/schema.sql    estrutura do banco
```

## Configuração da publicação (uma vez)

Em **Settings → Secrets and variables → Actions → Secrets**, cadastre:

| Secret | O que é |
|---|---|
| `FTP_SERVER` | Endereço FTP informado pela Locaweb |
| `FTP_USERNAME` | Usuário FTP |
| `FTP_PASSWORD` | Senha FTP |
| `DB_HOST` | Servidor do banco MySQL (painel da Locaweb) |
| `DB_NAME` | Nome do banco |
| `DB_USER` | Usuário do banco |
| `DB_PASSWORD` | Senha do banco |
| `APP_KEY` | Frase secreta longa (mín. 32 caracteres) usada para criptografar dados |
| `SETUP_TOKEN` | Código para a página de instalação (mín. 16 caracteres) |

Opcionais, em **Variables**: `FTP_SERVER_DIR` (padrão `/web/superahome/`), `FTP_PROTOCOL` (padrão `ftps`; use `ftp` se a Locaweb recusar), `PRETTY_URLS` (`false` se as URLs amigáveis não funcionarem), `APP_DEBUG` (`true` só para diagnóstico).

> ⚠️ Nunca troque a `APP_KEY` depois de conectar hubs reais: os tokens guardados deixariam de ser lidos.

## Primeiro acesso

1. Após a publicação, abra `https://SEU-DOMINIO/superahome/instalar` e informe o `SETUP_TOKEN`.
2. Crie sua conta em `/cadastrar`.
3. No painel, clique em **Ativar demonstração** para ver dispositivos simulados.
4. Para verificar se está tudo no ar: `/saude`.

## Rodando localmente

Copie `config/config.example.php` para `config/config.local.php`, preencha o banco e rode `php -S localhost:8000`.
