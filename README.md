# oxid-nova/merchant-server

Example merchant application (tier 3): one merchant module that receives events, on the merchant SDK only.

It shows how a merchant application uses the platform (architecture document, section 9):

- It is a separate process in its own container, with its own PostgreSQL database.
- It requires the merchant SDK only. No kernel package, no kernel-contracts package, no domain package and no
  contract package is in `composer.lock`; the gate `boundaries` refuses such a requirement.
- It has one merchant module, `acme/state-log` (`modules/state-log/composer.json`, `extra.platform`). The
  module subscribes to the event `plugin.state_changed@1`. For each event it reads the name of the plugin
  through the public API (scope `plugins:read`) and writes the change into the table `state_changes`.
  It subscribes also to the event `customer.created@1`: each new customer is one line of the application
  log with the domain of the e-mail address.
  The code of the module is in `src/StateLog`, so that the quality gate checks it. A real module has its
  own repository.

| Address | Content |
| ------- | ------- |
| `POST /platform/events/acme/state-log` | The events of the platform (event endpoint of the SDK; signature required) |
| `GET /state-changes` | The newest 500 lines of the log of the module as JSON, in the order in which the changes occurred. Each client with a certificate of the certificate authority can read it: this is an example |
| `GET /products/<sku>` | A product of the platform catalog as JSON (`sku`, `active`, `name`, `categories`, `updated_at`), read through the SDK at each request (scope `catalog:read`); 404 for a SKU that the platform does not have |
| `GET /customers/<id>` | A customer of the platform as JSON without personal data (`id`, `email_domain`, `customer_group`, `active`, `addresses` as a number), read through the SDK at each request (scope `customers:read`); 404 for an ID that the platform does not have |
| `GET /health` | Health of the container; also on `127.0.0.1:8080` inside the container without TLS |

The application listens on port 8443 with mutual TLS only. It has no mode without TLS.

## Run it with a platform

The platform runtime (`oxid-nova/platform`) runs already. All certificates come from one certificate
authority. For development, `platform/bin/dev-certificates.sh <folder> operator state-log host:merchant-server`
makes them. Never commit a certificate, a key or a signing key.

```sh
./bin/build-image.sh                              # prints oxid-nova/merchant-server:<version>
cp deploy/.env.dist deploy/.env                   # set the values; .env is ignored by git
docker compose --file deploy/compose.yaml up --detach merchant-db

# 1. Register the module. This call needs the client of the operator (scope "plugins:write").
docker compose --file deploy/compose.yaml run --rm \
    --env PLATFORM_CLIENT_ID=operator \
    --env PLATFORM_CLIENT_CERTIFICATE=/run/merchant/tls/operator.pem \
    --env PLATFORM_CLIENT_KEY=/run/merchant/tls/operator.key \
    merchant-server vendor/bin/merchant-sdk platform:register

# 2. In the platform runtime: the API client of the module, and the signing key into the secret folder.
vendor/bin/kernel client:create state-log /certificates/state-log.pem --plugin=acme/state-log \
    --scope=plugins:read --scope=catalog:read --scope=customers:read
vendor/bin/kernel plugin:signing-key acme/state-log | head -n 1 > <signing keys folder>/acme.state-log.key

# 3. Start the application, then enable the plugin (operator; API call or SDK: plugins()->enable(<id>)).
docker compose --file deploy/compose.yaml up --detach
```

After step 3 the platform sends each state change of a plugin to the application:
`GET https://merchant-server:8443/state-changes` shows them.

## Configuration

Each variable is required; `.env.dist` names them. `PLATFORM_*` is the connection of the SDK to the platform.

| Variable | Content |
| -------- | ------- |
| `MERCHANT_DATABASE_URL` | `postgresql://<user>:<password>@<host>:<port>/<database>` of the own database |
| `MERCHANT_SIGNING_KEYS` | Folder with one file `<vendor>.<module>.key` for each module (secret) |
| `MERCHANT_TLS_CERTIFICATE`, `MERCHANT_TLS_KEY` | Server certificate and key of the application (files) |
| `MERCHANT_TLS_CLIENT_CA` | CA certificate that signed the certificate of the platform (file) |
| `MERCHANT_WORKER_COUNT` | Number of PHP workers; the image sets 2 |
| `MERCHANT_BASE_URL` | Address of the application for the platform, `https` only; read by `platform:register` |

## Development

Docker is the only tool that the host needs.

```sh
./bin/pre-commit-check.sh --full          # all gates; must end with "Status: COMMITABLE" before every commit
./bin/pre-commit-check.sh --gate=unit     # one gate: phpcs, phpstan, phpmd, suppressions, dead-code,
                                          # boundaries, gitleaks, unit, integration
```

The integration tests need a database (`DATABASE_URL`, as in the other packages):

```sh
DATABASE_URL=postgresql://nova:nova@127.0.0.1:5432/nova ./bin/pre-commit-check.sh --full
```

The engineering rules are in `docs/_engeneering_requirements.md` of the repository `oxid-nova/docs`.
