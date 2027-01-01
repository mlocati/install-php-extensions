# install-php-extensions

[![Tests](https://github.com/mlocati/install-php-extensions/actions/workflows/tests.yml/badge.svg)](https://github.com/mlocati/install-php-extensions/actions/workflows/tests.yml)

install-php-extensions (IPE) installs PHP extensions with a single command: it chooses a version of the extensions that is compatible with your PHP, installs the system packages they need, compiles them and enables them.

It works on:

- the official [Docker PHP images](https://hub.docker.com/_/php), both the Debian and the Alpine variants;
- Debian 9 (Stretch) or later, with PHP installed from the Debian packages or from the [repository of Ondřej Surý](https://packages.sury.org/php/);
- Ubuntu 16.04 or later, with PHP installed from the Ubuntu packages or from the packages of Ondřej Surý (his [PPA](https://launchpad.net/~ondrej/+archive/ubuntu/php) or his [repository](https://packages.sury.org/php/));
- Alpine Linux 3.15 or later, with PHP installed from the Alpine packages;
- [Wolfi](https://github.com/wolfi-dev) and the Chainguard images based on it, with PHP installed from the Wolfi packages (see [Wolfi](#wolfi));
- Enterprise Linux 8 or later (AlmaLinux, CentOS Stream, Oracle Linux, Red Hat Enterprise Linux, Rocky Linux), with PHP installed from the system packages (including their module streams) or from the [packages of Remi](https://rpms.remirepo.net/) (see [Optional repositories on Enterprise Linux](#optional-repositories-on-enterprise-linux));
- Fedora, with PHP installed from the Fedora packages;
- Amazon Linux 2023, with PHP installed from the Amazon Linux packages;
- macOS, with PHP installed with [Homebrew](https://brew.sh) (see [macOS](#macos)).

When PHP has been installed by the system packager (APT, APK, DNF or Homebrew), IPE may install the extensions from its packages whenever they are available (see the `--system-packages` option).

    install-php-extensions gd xdebug

## Getting IPE

IPE is distributed as a PHAR file attached to the [releases](https://github.com/mlocati/install-php-extensions/releases), in three variants:

- `install-php-extensions`: not compressed;
- `install-php-extensions-gz`: smaller, but it requires the zlib PHP extension (which should be always available in the official Docker PHP images);
- `install-php-extensions-debug`: not compressed, and with the original PHP source code, so that the error messages point to the right lines of the source files.

All the PHAR files are also available in the `ghcr.io/mlocati/install-php-extensions` Docker image.

IPE requires the phar PHP extension.
It's always available in the official Docker PHP images and with the Debian and Ubuntu packages, but the Alpine packages provide it separately: install the package with the name of the PHP package followed by `-phar` (for example, `apk add php84-phar`).
Also, on Alpine the `php` command is available only when PHP is installed with the default PHP package of the Alpine version (for example, `php85` for Alpine 3.24).
With the other PHP packages, you have to run IPE with the PHP command of that package: for example, with `php84` you have to use `php84 /usr/local/bin/install-php-extensions gd xdebug`.

### Installing IPE on a system

```sh
sudo curl -sSLf \
    -o /usr/local/bin/install-php-extensions \
    https://github.com/mlocati/install-php-extensions/releases/latest/download/install-php-extensions
sudo chmod +x /usr/local/bin/install-php-extensions
sudo install-php-extensions gd xdebug
```

On Linux, IPE must be run as root, since it installs system packages.
On macOS, run `install-php-extensions` as your user, without `sudo` (see [macOS](#macos)).

### Using IPE in a Dockerfile

You can download IPE with `ADD`:

```Dockerfile
FROM php:8.4-cli

ADD --chmod=0755 https://github.com/mlocati/install-php-extensions/releases/latest/download/install-php-extensions /usr/local/bin/

RUN install-php-extensions gd xdebug
```

Or with `curl`:

```Dockerfile
FROM php:8.4-cli

RUN curl -sSLf \
        -o /usr/local/bin/install-php-extensions \
        https://github.com/mlocati/install-php-extensions/releases/latest/download/install-php-extensions-gz && \
    chmod +x /usr/local/bin/install-php-extensions && \
    install-php-extensions gd xdebug
```

Or you can copy it from the IPE Docker image, which is available for all the platforms of the official Docker PHP images:

```Dockerfile
FROM php:8.4-cli

COPY --from=ghcr.io/mlocati/install-php-extensions:latest /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions gd xdebug
```

The image also contains the other variants: `/usr/bin/install-php-extensions-gz` (which requires the zlib PHP extension) and `/usr/bin/install-php-extensions-debug`.

### Using a specific version of IPE

The URLs and the image above provide the most recent release of IPE, so a new release may change what IPE does.
To always use the same version, replace `latest/download` with `download/<version>` in the URLs, where `<version>` is the version of a [release](https://github.com/mlocati/install-php-extensions/releases) (for example `0.0.1`):

```
https://github.com/mlocati/install-php-extensions/releases/download/0.0.1/install-php-extensions
```

Likewise, replace the `latest` tag of the Docker image with the version (for example `0.0.1`).
The image is also tagged with the major and minor versions (for example `1.2` for the most recent `1.2.x` release) and, starting from version 1, with the major version (for example `1`).

```Dockerfile
COPY --from=ghcr.io/mlocati/install-php-extensions:0.0.1 /usr/bin/install-php-extensions /usr/local/bin/
```

Pre-releases (like `1.0.0-beta1`) are never provided by the `latest` URLs and tags: you can use them only by specifying their version.

### Building IPE

You can also build the PHAR files from the source code (you need PHP with the `phar.readonly` setting turned off, which the `build-phar` Composer script does for you):

```sh
git clone https://github.com/mlocati/install-php-extensions.git
cd install-php-extensions
composer install --no-dev
# Not compressed
composer run-script build-phar -- install-php-extensions
# Compressed with gzip
composer run-script build-phar -- --compress=gz install-php-extensions-gz
# With the original PHP source code, for debugging
composer run-script build-phar -- --no-strip install-php-extensions-debug
```

## Specifying the extensions

Every argument identifies an extension to be installed:

| Argument | Example | Description |
|---|---|---|
| Handle | `xdebug` | One of the [supported PHP extensions](#supported-php-extensions): depending on the extension and on the PHP version, IPE takes it from the PHP source code, from Packagist/Composer or from PECL |
| Composer package | `vendor/name` | A PHP extension published as a Composer package on Packagist (like the ones installed by PIE) |
| PHP bundled extension | `php/name` | One of the [supported PHP extensions](#supported-php-extensions) bundled in the PHP source code (in some or all the PHP versions): it's the same as its handle (for example, `php/imap` is the same as `imap`) |
| GitHub shortcut | `gh:organization/repository@ref` | The source code of a GitHub repository, where `ref` is a commit, a tag or a branch |
| GitLab shortcut | `gl:group/project@ref` | The source code of a repository on gitlab.com (also in subgroups, like `gl:group/subgroup/project@ref`), where `ref` is a commit, a tag or a branch |
| Codeberg shortcut | `cb:owner/repository@ref` | The source code of a Codeberg repository, where `ref` is a commit, a tag or a branch |
| Bitbucket shortcut | `bb:workspace/repository@ref` | The source code of a Bitbucket repository, where `ref` is a commit, a tag or a branch |
| URL | `https://example.com/extension.tar.gz` | An archive containing the source code of the extension |
| Local directory | `./path/to/extension` | A directory containing the source code of the extension (the path must start with `/`, `./` or `../`) |

If the source code is not in the root directory of the repository or of the archive, append `#` followed by its path, for example:

- `gh:organization/repository@main#path/to/extension`
- `https://example.com/archive.tar.gz#path/to/extension`

## Specifying the versions

By default, IPE installs the most recent stable version of the extensions compatible with your PHP (some extensions use a different default for some PHP versions).

To choose a version of an extension specified with its handle or with its Composer package name, append `:` followed by the version requirements, using the [Composer syntax](https://getcomposer.org/doc/articles/versions.md#writing-version-constraints):

> [!WARNING]
>
> The arguments containing spaces or characters like `*`, `<`, `>` and `|` must be quoted, for example `'xdebug:3.3.*'` or `'xdebug:>=3.2 <3.4'`.

| Argument | Installed version |
|---|---|
| `xdebug:^3.3` | The most recent 3.x version, starting from 3.3.0 |
| `xdebug:~3.3.0` or `xdebug:3.3.*` | The most recent 3.3.x version |
| `xdebug:3.3.2` | Exactly 3.3.2 |
| `xdebug:3.4.0beta1` | Exactly 3.4.0beta1 |
| `xdebug:@beta` | The most recent version whose stability is beta or better |
| `xdebug:^3.4@RC` | The most recent 3.x version, starting from 3.4.0, whose stability is RC or better |

Please remark that:

- the stability levels are, from the lowest to the highest, `dev`, `alpha`, `beta`, `RC` and `stable`: without `@`, only stable versions are considered
- a version without operators is an exact version: `xdebug:3.3` means 3.3.0, not the most recent 3.3.x version
- exact versions are installed whatever their stability, and without checking if they are compatible with your PHP
- for the extensions bundled with PHP, the version is the one of PHP: if it doesn't satisfy the requirements, IPE looks for the extension in the other sources

### Extensions that are already installed

By default IPE skips the extensions that are already installed, even if their version doesn't satisfy the version requirements (it just warns about it).

With the `--allow-upgrade` option, IPE replaces the installed extensions whose version doesn't satisfy the version requirements: for example, if solr 2.9.3 is installed, `install-php-extensions --allow-upgrade 'solr:^2.10'` installs the most recent 2.x version of solr.
Please remark that:

- the ini files that load the extensions are left untouched, so the settings you added to them are preserved;
- the extensions asked without version requirements are never replaced;
- the installed version is replaced also when the version requirements ask for an older one;
- IPE doesn't replace the extensions that are part of PHP, the ones installed by the system packager (APT, APK, DNF or Homebrew), and the ones whose installed version (or whose version to be installed) can't be detected;
- the processes that already loaded the extension (like php-fpm or the web server) must be restarted.

## Supported PHP extensions

The extensions marked with &#x24D8; have some [notes](#extension-notes).
Below the handles there are the Composer package names that can be used to specify the extensions.

<!-- START OF SUPPORTED PHP EXTENSIONS TABLE -->
<!-- Generated by scripts/update-readme.php: do not edit -->

| Extension | PHP 8.6 | PHP 8.5 | PHP 8.4 | PHP 8.3 | PHP 8.2 | PHP 8.1 | PHP 8.0 | PHP 7.4 | PHP 7.3 | PHP 7.2 | PHP 7.1 | PHP 7.0 | PHP 5.6 | PHP 5.5 |
|:---:|:---:|:---:|:---:|:---:|:---:|:---:|:---:|:---:|:---:|:---:|:---:|:---:|:---:|:---:|
| amqp[&#x24D8;](#amqp)<br><sub>php-amqp/php-amqp</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| apcu<br><sub>apcu/apcu</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| apcu_bc |  |  |  |  |  |  |  | &check; | &check; | &check; | &check; | &check; |  |  |
| ast<br><sub>nikic/php-ast</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| bcmath<br><sub>php/bcmath</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| bitset<br><sub>pecl/bitset</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| blackfire[&#x24D8;](#blackfire) | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| brotli<br><sub>kjdev/brotli</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| bz2<br><sub>php/bz2</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| calendar<br><sub>php/calendar</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| cassandra[&#x24D8;](#cassandra)<br><sub>codelieutenant/scylla-driver</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |
| cmark |  |  |  |  |  |  |  | &check; | &check; | &check; | &check; | &check; |  |  |
| csv<br><sub>girgias/csv</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |
| curl<br><sub>php/curl</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| dba<br><sub>php/dba</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| ddtrace[&#x24D8;](#ddtrace) | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| decimal<br><sub>php-decimal/ext-decimal</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| dom<br><sub>php/dom</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| ds<br><sub>php-ds/ext-ds</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| ecma_intl[&#x24D8;](#ecma_intl) |  |  |  | &check; | &check; |  |  |  |  |  |  |  |  |  |
| enchant[&#x24D8;](#enchant)<br><sub>php/enchant</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| ev<br><sub>osmanov/pecl-ev</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| event<br><sub>osmanov/pecl-event</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| excimer<br><sub>wikimedia/excimer</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |
| exif<br><sub>php/exif</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| ffi<br><sub>php/ffi</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |
| fileinfo<br><sub>php/fileinfo</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| ftp<br><sub>php/ftp</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| gd[&#x24D8;](#gd)<br><sub>php/gd</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| gearman |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| geoip[&#x24D8;](#geoip)<br><sub>rlerdorf/geoip</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| geos[&#x24D8;](#geos) | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| geospatial<br><sub>php-geospatial/geospatial</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| gettext<br><sub>php/gettext</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| gmagick |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| gmp<br><sub>php/gmp</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| gnupg |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| grpc<br><sub>grpc/grpc-php-ext</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| http<br><sub>m6w6/ext-http</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| iconv<br><sub>php/iconv</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| igbinary<br><sub>igbinary/igbinary</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| imagick<br><sub>imagick/imagick</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| imap[&#x24D8;](#imap)<br><sub>php/imap</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| inotify[&#x24D8;](#inotify)<br><sub>arnaud-lb/inotify</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| interbase[&#x24D8;](#interbase)<br><sub>php/interbase</sub> |  |  |  |  |  |  |  |  | &check; | &check; | &check; | &check; | &check; | &check; |
| intl<br><sub>php/intl</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| ion |  | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |  |
| ioncube_loader |  | &check; | &check; | &check; | &check; | &check; |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| ip2location<br><sub>ip2location/ip2location-pie</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |
| jsmin |  |  |  |  |  |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| json_post<br><sub>m6w6/ext-json_post</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| jsonpath<br><sub>supermetrics/jsonpath</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |
| judy[&#x24D8;](#judy)<br><sub>orieg/judy</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |
| ldap<br><sub>php/ldap</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| luasandbox[&#x24D8;](#luasandbox)<br><sub>wikimedia/luasandbox</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| lz4[&#x24D8;](#lz4)<br><sub>kjdev/lz4</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |
| lzf<br><sub>pecl/lzf</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| mailparse<br><sub>pecl/mailparse</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| maxminddb<br><sub>maxmind-db/reader-ext</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |
| mbstring<br><sub>php/mbstring</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| mcrypt[&#x24D8;](#mcrypt)<br><sub>pecl/mcrypt<br>php/mcrypt</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| md4c | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |
| memcache |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| memcached<br><sub>php-memcached/php-memcached</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| memprof[&#x24D8;](#memprof)<br><sub>arnaud-lb/memprof</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| mongo |  |  |  |  |  |  |  |  |  |  |  |  | &check; | &check; |
| mongodb<br><sub>mongodb/mongodb-extension</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| mosquitto[&#x24D8;](#mosquitto) |  |  |  |  |  |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| msgpack<br><sub>msgpack/msgpack-php</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| mssql<br><sub>php/mssql</sub> |  |  |  |  |  |  |  |  |  |  |  |  | &check; | &check; |
| mysql<br><sub>php/mysql</sub> |  |  |  |  |  |  |  |  |  |  |  |  | &check; | &check; |
| mysqli<br><sub>php/mysqli</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| mysqlnd<br><sub>php/mysqlnd</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| newrelic[&#x24D8;](#newrelic) |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| nsq |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| oauth |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| oci8[&#x24D8;](#oci8)<br><sub>oci8/oci8<br>php/oci8</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| odbc<br><sub>php/odbc</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| opcache<br><sub>php/opcache</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| opencensus |  |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| openssl<br><sub>php/openssl</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| openswoole<br><sub>openswoole/ext-openswoole</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |
| opentelemetry<br><sub>open-telemetry/ext-opentelemetry</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |
| operator[&#x24D8;](#operator)<br><sub>jblo/operator</sub> |  | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |  |  |
| parallel[&#x24D8;](#parallel)<br><sub>pecl/parallel</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |
| parle[&#x24D8;](#parle) |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| pcntl<br><sub>php/pcntl</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| pcov<br><sub>pecl/pcov</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| pdo<br><sub>php/pdo</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| pdo_dblib<br><sub>php/pdo_dblib</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| pdo_firebird[&#x24D8;](#pdo_firebird)<br><sub>php/pdo_firebird</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| pdo_mysql<br><sub>php/pdo_mysql</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| pdo_oci[&#x24D8;](#pdo_oci)<br><sub>pecl/pdo_oci<br>php/pdo_oci</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| pdo_odbc<br><sub>php/pdo_odbc</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| pdo_pgsql<br><sub>php/pdo_pgsql</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| pdo_snowflake[&#x24D8;](#pdo_snowflake) | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| pdo_sqlsrv[&#x24D8;](#pdo_sqlsrv)<br><sub>microsoft/pdo_sqlsrv</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| pgsql<br><sub>php/pgsql</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| phalcon<br><sub>phalcon/cphalcon</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |
| php_trie[&#x24D8;](#php_trie) |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |
| phpy[&#x24D8;](#phpy) |  | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |  |
| pkcs11<br><sub>gamringer/pkcs11</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |
| posix<br><sub>php/posix</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| pq<br><sub>m6w6/ext-pq</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| propro |  |  |  |  |  |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| protobuf<br><sub>google/protobuf-ext</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| pspell[&#x24D8;](#pspell)<br><sub>php/pspell</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| psr | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| pthreads[&#x24D8;](#pthreads) |  |  |  |  |  |  |  |  |  |  |  | &check; | &check; | &check; |
| raphf<br><sub>m6w6/ext-raphf</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| rdkafka[&#x24D8;](#rdkafka)<br><sub>rdkafka/rdkafka</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| recode[&#x24D8;](#recode)<br><sub>php/recode</sub> |  |  |  |  |  |  |  |  | &check; | &check; | &check; | &check; | &check; | &check; |
| redis<br><sub>phpredis/phpredis</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| relay[&#x24D8;](#relay)<br><sub>cachewerk/ext-relay</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |
| rrd |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| saxon[&#x24D8;](#saxon) |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| seasclick |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| seaslog |  |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| session<br><sub>php/session</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| shmop<br><sub>php/shmop</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| simdjson[&#x24D8;](#simdjson) |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |
| simplexml<br><sub>php/simplexml</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| smbclient |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| snappy<br><sub>kjdev/snappy</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| snmp[&#x24D8;](#snmp)<br><sub>php/snmp</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| snuffleupagus[&#x24D8;](#snuffleupagus) | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| soap<br><sub>php/soap</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| sockets<br><sub>php/sockets</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| sodium[&#x24D8;](#sodium)<br><sub>php/sodium</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |
| solr<br><sub>pecl/solr</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| sourceguardian |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| spx<br><sub>noisebynorthwest/php-spx</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| sqlsrv[&#x24D8;](#sqlsrv)<br><sub>microsoft/sqlsrv</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| ssh2<br><sub>pecl/ssh2</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| statgrab<br><sub>iliaal/statgrab</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |
| stomp |  |  | &check; | &check; | &check; |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| swoole[&#x24D8;](#swoole)<br><sub>swoole/swoole</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| sybase_ct<br><sub>php/sybase_ct</sub> |  |  |  |  |  |  |  |  |  |  |  |  | &check; | &check; |
| sync |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| sysvmsg<br><sub>php/sysvmsg</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| sysvsem<br><sub>php/sysvsem</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| sysvshm<br><sub>php/sysvshm</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| tensor<br><sub>rubix/tensor_ext</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |
| tideways[&#x24D8;](#tideways) | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| tidy<br><sub>php/tidy</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| timezonedb<br><sub>pecl/timezonedb</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| tokenizer<br><sub>php/tokenizer</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| translit<br><sub>derickr/translit</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| uopz<br><sub>krakjoe/uopz</sub> |  |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| uploadprogress |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| uuid<br><sub>pecl/uuid</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| uv<br><sub>amphp/uv</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |
| v8js[&#x24D8;](#v8js) |  | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |
| vips[&#x24D8;](#vips) |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| vld<br><sub>derickr/vld</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| wddx<br><sub>php/wddx</sub> |  |  |  |  |  |  |  |  | &check; | &check; | &check; | &check; | &check; | &check; |
| wikidiff2[&#x24D8;](#wikidiff2)<br><sub>wikimedia/wikidiff2</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |
| xattr[&#x24D8;](#xattr)<br><sub>pecl/xattr</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| xdebug<br><sub>xdebug/xdebug</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| xdiff<br><sub>pecl/xdiff</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| xenforo/libvips[&#x24D8;](#xenforolibvips) | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |  |
| xhprof | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| xlswriter<br><sub>viest/xlswriter</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| xml<br><sub>php/xml</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| xmldiff<br><sub>pecl/xml-xmldiff</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| xmlreader<br><sub>php/xmlreader</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| xmlrpc<br><sub>php/xmlrpc</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| xmlwriter<br><sub>php/xmlwriter</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| xpass[&#x24D8;](#xpass)<br><sub>remi/xpass</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |
| xsl<br><sub>php/xsl</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| yac<br><sub>laruence/yac</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| yajl_stream[&#x24D8;](#yajl_stream)<br><sub>vlydev/yajl-stream</sub> |  | &check; | &check; | &check; | &check; |  |  |  |  |  |  |  |  |  |
| yaml<br><sub>pecl/yaml</sub> |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| yar<br><sub>laruence/yar</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| zephir_parser | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |  |  |
| zip<br><sub>pecl/zip<br>php/zip</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| zmq |  |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| zookeeper[&#x24D8;](#zookeeper) |  | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |
| zstd<br><sub>kjdev/zstd</sub> | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; | &check; |

*Number of supported extensions: 179*

<!-- Generated by scripts/update-readme.php: do not edit -->
<!-- END OF SUPPORTED PHP EXTENSIONS TABLE -->


## Command line options

These options apply to all the extensions (the options of specific extensions are listed in the [extension notes](#extension-notes)):

<!-- START OF GENERAL CLI OPTIONS -->
<!-- Generated by scripts/update-readme.php: do not edit -->

| Option | Description | Default |
|---|---|---|
| `--php[=]value` | The php command (or the path of the PHP CLI binary) for which the extensions should be installed | the PHP running install-php-extensions |
| `--from-composer-json[=value]` | Also install the extensions listed in the require and require-dev sections of a composer.json file | composer.json in the current directory |
| `--from-composer-lock[=value]` | Also install the extensions required by the project and by its dependencies, as listed in a composer.lock file | composer.lock in the current directory |
| `--no-dev` | Ignore the development requirements of the project in --from-composer-json and --from-composer-lock |  |
| `--show-options` | Show the options that can be specified for the extensions (including the ones declared by their source code), without installing them |  |
| `--ignore-unknown-extensions` | Ignore unknown extensions instead of aborting |  |
| `--unsupported-extensions[=]<abort\|force\|skip>` | What to do with extensions that are known not to work in the current environment. | `abort` |
| `--allow-upgrade` | Replace the installed extensions whose version doesn't satisfy the asked version requirements (their ini files are left untouched) |  |
| `--system-packages[=]<auto\|never\|only>` | When PHP has been installed by the system packager (APT, APK, DNF or Homebrew), install the extensions from its packages: when available (auto), never, or only from them (only). | `auto` |
| `--build-type[=]<optimized\|with-symbols\|debug>` | How to compile the extensions: optimized (debug symbols stripped), with-symbols (optimized, keeping the debug symbols), debug (no optimizations, with debug symbols) | `optimized` |
| `--cpus[=]value` | Number of parallel processors to be used while compiling (0: all the available ones) | all the available ones |
| `--git-submodules` | Fetch the git submodules missing from the source code of the extensions |  |
| `--skip-check` | Don't check that PHP loads the extensions correctly before enabling them |  |
| `--dont-enable` | Disable the extensions at the end of the installation (they can be enabled later with --enable) |  |
| `--enable[=]value` | Enable the extension loaded by this ini file, by uncommenting its extension= and zend_extension= lines, or with phpenmod for the files in the mods-available directory of Debian and Ubuntu (can be specified multiple times) |  |
| `--disable[=]value` | Disable the extension loaded by this ini file, by commenting out its extension= and zend_extension= lines, or with phpdismod for the files in the mods-available directory of Debian and Ubuntu (can be specified multiple times) |  |
| `--ini-basename[=]value` | The name of the ini files that enable the extensions (without .ini): use the {priority} and {name} placeholders, or compat for the names used by the official Docker PHP images (see https://github.com/mlocati/install-php-extensions#names-of-the-ini-files) | compat in the official Docker PHP images, {priority}-{name} otherwise |
| `--keep-systempackager-cache[=]<yes\|no>` | Keep the system packager (APT, APK, DNF or Homebrew) cache after installing PHP extensions | no in the official Docker PHP images, yes otherwise |
| `--apt-debian-fix-archived[=]<yes\|no>` | Update the APT repositories for archived Debian systems | yes in the official Docker PHP images, no otherwise |
| `--apt-debian-archiveurl-default[=]value` | The URL for APT for archived Debian systems | `http://archive.debian.org/debian` |
| `--apt-debian-archiveurl-security[=]value` | The security URL for APT for archived Debian systems | `http://archive.debian.org/debian-security` |
| `--apt-debian-archiveurl-updates[=]value` | The updates URL for APT for archived Debian systems | `http://archive.debian.org/debian` |
| `--no-proxy` | Don't use the proxy configured in the HTTP_PROXY (or http_proxy) environment variable |  |
| `--download-insecure` | Don't verify the TLS certificates of the servers when downloading files |  |
| `--download-retry[=]value` | How many times a failed download should be retried | `0` |
| `--download-delay[=]value` | The number of seconds to wait before retrying a failed download | `5` |
| `--fix-letsencrypt[=]<yes\|no>` | Fix the root CA certificate of Let's Encrypt on old systems | yes in the official Docker PHP images, no otherwise |
| `--cache-dir[=]value` | The path to an existing writable directory for dowloaded files cache |  |
| `--cache-maxage[=]value` | The maximum age of cached files (e.g. '30' or '30s' for 30 seconds, '8h' for 8 hours, '7d' for 7 days). With 0 they never expire, so new versions of the extensions won't be detected | `0` |
| `--temp-dir[=]value` | The path to an existing writable directory where temporary files should be stored |  |
| `--verbose` | Print debug information |  |
| `--save-report-to[=]value` | Write to this file a JSON report of what has been installed, and how |  |
| `--save-persistent-packages-to[=]value` | Write to this file the space-separated list of the system packages that have been installed and kept after the installation |  |
| `--save-volatile-packages-to[=]value` | Write to this file the space-separated list of the system packages that have been installed and removed after the installation |  |
| `--install-composer` | Install Composer |  |
| `--composer-path[=]value` | The directory (or full path) where Composer should be installed (must be specified on Windows) |  |
| `--composer-version[=]value` | The Composer version to be installed (stable, 1, 2.2, 2, 2.9.1, ...) | `stable` |

<!-- Generated by scripts/update-readme.php: do not edit -->
<!-- END OF GENERAL CLI OPTIONS -->

### Options of the extensions

The options of the extensions are specified with `--<handle>:<option>[=<value>]` (or `--<vendor>/<name>:<option>[=<value>]` for the extensions specified with their Composer package).
For the extensions specified with a URL or a directory, use the name declared in their `package.xml` or `composer.json` (for example `install-php-extensions gh:krakjoe/apcu@master --apcu:enable-apcu-debug`): without these files, they don't accept options.
Besides the options declared by IPE (listed in the [extension notes](#extension-notes)), the extensions accept the configure options declared by their source code (in `package.xml` or `composer.json`), which may change from one version to another.
The configure options are accepted in their opposite form too: for example `--swoole:without-swoole-ssh2` is the same as `--swoole:with-swoole-ssh2=no`.

`--show-options` lists all of them, without installing anything:

```sh
install-php-extensions --show-options redis:^6.3
```

For every option, it shows its description and its default value.

### Names of the ini files

`--ini-basename` sets the name of the ini files that enable the extensions (without `.ini`), with these placeholders:

- `{priority}`: the priority of the extension, with two digits from 00 to 99 (80 for most extensions), so that the extensions are loaded in the right order
- `{name}`: the name of the extension

Each placeholder must be used once, `{priority}` before `{name}`.
The other characters can be letters, digits, `_`, `-` and `.`, but the name can't start or end with a dot.
For example, with the default `{priority}-{name}` the calendar extension is enabled by `80-calendar.ini`.

In the official Docker PHP images the default is `compat`: the ini files are named like the ones created by `docker-php-ext-enable` (`docker-php-ext-<name>.ini`), or `xx-php-ext-<name>.ini` for the extensions that must be loaded after the others.


## Extension notes

Some extensions have limitations, or specific command line options:

<!-- START OF EXTENSION NOTES -->
<!-- Generated by scripts/update-readme.php: do not edit -->

### amqp

Not available on:

- Ubuntu 14.04 (the version of the librabbitmq library of this system is too old)
- Amazon Linux 2023 (this system does not provide the librabbitmq library)

### blackfire

Not available on:

- Amazon Linux 2023 with PHP 5 (the probe for PHP 5 requires glibc 2.33 or older)
- Debian 12 to 15 with PHP 5 (the probe for PHP 5 requires glibc 2.33 or older)
- Enterprise Linux 9 to 10 with PHP 5 (the probe for PHP 5 requires glibc 2.33 or older)
- Fedora with PHP 5 (the probe for PHP 5 requires glibc 2.33 or older)
- Ubuntu 22.04 to 26.10 with PHP 5 (the probe for PHP 5 requires glibc 2.33 or older)

### cassandra

Not available on:

- Debian 8 to 9 (the extension can't be compiled with the compiler or the libraries of this system)
- Wolfi and Chainguard (this system doesn't provide the Cassandra driver)

### ddtrace

Not available on:

- Debian 8 (the extension can't be installed on this system)
- macOS (Datadog doesn't provide the extension for this system)

Command line options:

| Option | Description | Default |
|---|---|---|
| `--ddtrace:enable-appsec` | Enable the application security module |  |
| `--ddtrace:enable-profiling` | Enable the profiling module |  |

### ecma_intl

Not available on:

- Debian 10 to 11 (the extension is not compatible with the version of the ICU library of this system)
- Debian 13 (the extension is not compatible with the version of the ICU library of this system)
- Alpine 3.22 to 3.25 (the extension is not compatible with the version of the ICU library of this system)
- Enterprise Linux 8 to 9 (the extension is not compatible with the version of the ICU library of this system)
- Amazon Linux 2023 (the extension is not compatible with the version of the ICU library of this system)
- Wolfi and Chainguard (the extension is not compatible with the version of the ICU library of this system)

### enchant

Not available on:

- macOS with PHP 5 (Homebrew doesn't provide enchant 1)
- macOS with PHP 7 (Homebrew doesn't provide enchant 1)
- Wolfi and Chainguard with PHP 5 (this system doesn't provide enchant 1)
- Wolfi and Chainguard with PHP 7 (this system doesn't provide enchant 1)

### gd

Command line options:

| Option | Description | Default |
|---|---|---|
| `--gd:without-avif` | Skip the AVIF support if it would require compiling libaom, libyuv and libavif |  |

### geoip

Not available on:

- Amazon Linux (this system doesn't provide the GeoIP library)
- macOS (Homebrew doesn't provide the GeoIP library)

### geos

Not available on:

- Alpine 3.0 to 3.8 (this system doesn't provide the GEOS library)
- Alpine 3.9 to 3.10 (the extension can't be compiled with the compiler or the libraries of this system)

### imap

Not available on:

- Amazon Linux (this system doesn't provide the c-client library)
- Enterprise Linux 9 to 10 (this system doesn't provide the c-client library)
- Fedora (this system doesn't provide the c-client library)
- Wolfi and Chainguard (this system doesn't provide the c-client library)

### inotify

Not available on macOS (inotify is an API of the Linux kernel)

### interbase

Not available on Amazon Linux 2023 (this system doesn't provide the Firebird client library)

### judy

Not available on:

- Alpine 3.13 to 3.15 (the extension can't be compiled with the compiler or the libraries of this system)
- Enterprise Linux 8 (this system doesn't provide the Judy library)

### luasandbox

Not available on:

- Amazon Linux 2023 (this system doesn't provide Lua 5.1)
- macOS (Homebrew doesn't provide Lua 5.1)
- Wolfi and Chainguard (this system doesn't provide Lua 5.1)

### lz4

Not available on:

- Alpine 3.0 to 3.8 (the version of the LZ4 library of this system is too old)
- Debian 8 (the version of the LZ4 library of this system is too old)
- Ubuntu 14.04 (the version of the LZ4 library of this system is too old)

### mcrypt

Not available on:

- Enterprise Linux 10 (this system doesn't provide the mcrypt library)
- Amazon Linux 2023 (this system doesn't provide the mcrypt library)
- macOS (Homebrew doesn't provide the mcrypt library)

### memprof

Not available on:

- thread-safe (ZTS) builds of PHP
- Alpine 3.0 to 3.8 (this system doesn't provide the Judy library)
- Alpine 3.9 to 3.15 (the extension can't be compiled with the compiler or the libraries of this system)
- Enterprise Linux 8 (this system doesn't provide the Judy library)

### mosquitto

Not available on Amazon Linux 2023 (this system doesn't provide the Mosquitto library)

### newrelic

Not available on:

- thread-safe (ZTS) builds of PHP
- macOS (New Relic doesn't provide the agent for this system)

Command line options:

| Option | Description | Default |
|---|---|---|
| `--newrelic:install-daemon` | Also install the New Relic daemon |  |
| `--newrelic:keep-log` | Keep the log file of the New Relic installer |  |

### oci8

Command line options:

| Option | Description | Default |
|---|---|---|
| `--oci8:with-oci8[=]value` | The kind and the path of the Oracle client |  |

### operator

Not available on thread-safe (ZTS) builds of PHP

### parallel

Not available on non-thread-safe (NTS) builds of PHP

### parle

Not available on Debian 8 (the extension can't be compiled with the compiler or the libraries of this system)

### pdo_firebird

Not available on Amazon Linux 2023 (this system doesn't provide the Firebird client library)

### pdo_oci

Command line options:

| Option | Description | Default |
|---|---|---|
| `--pdo_oci:with-pdo-oci[=]value` | The kind and the path of the Oracle client |  |

### pdo_snowflake

Not available on:

- Alpine (the vendor only supports glibc)
- Debian 8 (the extension requires OpenSSL 1.1)
- Ubuntu 14.04 to 16.04 (the extension requires OpenSSL 1.1)
- Enterprise Linux 8 with PHP 8.5 (the extension includes OpenSSL 3, which is not compatible with the OpenSSL 1.1 of this system)
- Enterprise Linux 8 with PHP 8.6 (the extension includes OpenSSL 3, which is not compatible with the OpenSSL 1.1 of this system)
- Fedora 45 with PHP 8.5 (the extension includes OpenSSL 3, which is not compatible with the OpenSSL 4 of this system)
- Fedora 45 with PHP 8.6 (the extension includes OpenSSL 3, which is not compatible with the OpenSSL 4 of this system)
- Wolfi and Chainguard with PHP 8.5 (the extension includes OpenSSL 3, which is not compatible with the OpenSSL 4 of this system)
- Wolfi and Chainguard with PHP 8.6 (the extension includes OpenSSL 3, which is not compatible with the OpenSSL 4 of this system)

### pdo_sqlsrv

Not available on:

- Alpine 3.7 to 3.8 (the Microsoft ODBC Driver requires unixODBC 2.3.6 or later)
- Amazon Linux (Microsoft doesn't publish the ODBC Driver for this system)
- Fedora (Microsoft doesn't publish the ODBC Driver for this system)
- Wolfi and Chainguard (Microsoft doesn't publish the ODBC Driver for this system)

### php_trie

Not available on macOS (the extension can't be compiled with the compiler or the libraries of this system)

### phpy

Not available on:

- Debian 10 (the version of Python of this system is too old)
- Ubuntu 14.04 to 18.04 (the version of Python of this system is too old)

### pspell

Not available on Wolfi and Chainguard (this system doesn't provide the Aspell library)

### pthreads

Not available on non-thread-safe (NTS) builds of PHP

### rdkafka

Not available on Amazon Linux 2023 (this system does not provide the librdkafka library)

### recode

Not available on:

- Alpine 3.11 to 3.15 (the recode 3.7 library provided by this system does not work)
- Wolfi and Chainguard (this system doesn't provide the recode library)

### relay

Not available on:

- Alpine 3.10 to 3.16 with PHP ZTS (the vendor doesn't publish ZTS builds for this system)
- Alpine 3.17 with PHP ZTS (the ZTS build requires the ck library, which is not available)
- Alpine 3.22 to 3.25 with PHP ZTS (the ZTS build requires libhiredis 1.1.0, which is not available)
- Debian 10 to 11 with PHP ZTS (the vendor doesn't publish ZTS builds for this system)
- Debian 12 with PHP ZTS (the ZTS build requires libhiredis 1.1.0, which is not available)
- Amazon Linux 2023 with PHP ZTS (the ZTS build requires the ck library, which is not available)
- Enterprise Linux 8 with PHP ZTS (the vendor doesn't publish ZTS builds for this system)
- Enterprise Linux 9 with PHP ZTS (the ZTS build requires libhiredis 1.1.0, which is not available)
- Fedora 45 to 46 (the vendor builds require OpenSSL 3, but this system uses OpenSSL 4)
- macOS with PHP ZTS (the vendor doesn't publish ZTS builds for this system)
- Wolfi and Chainguard (the vendor doesn't publish builds for this system)

### saxon

Not available on:

- Alpine with PHP 7 (the source code of SaxonC does not compile (int64_t is not defined))
- macOS with PHP 7 (the versions of SaxonC that support PHP 7 are not compatible with this system)

Command line options:

| Option | Description | Default |
|---|---|---|
| `--saxon:edition[=]value` | The edition to be installed: EE (Enterprise), PE (Professional) or HE (Home) | `EE` |

### simdjson

Not available on Debian 8 to 9 (the extension can't be compiled with the compiler or the libraries of this system)

### snmp

Not available on:

- Enterprise Linux 9 to 10 with PHP 5 (the extension requires DES before PHP 8.0, but the SNMP library of this system doesn't support it)
- Enterprise Linux 9 to 10 with PHP 7 (the extension requires DES before PHP 8.0, but the SNMP library of this system doesn't support it)
- Fedora with PHP 5 (the extension requires DES before PHP 8.0, but the SNMP library of this system doesn't support it)
- Fedora with PHP 7 (the extension requires DES before PHP 8.0, but the SNMP library of this system doesn't support it)

### snuffleupagus

IPE installs snuffleupagus with its default rules, which also block IPE itself.
To run IPE again after snuffleupagus has been installed, you have two options:

- run it with the rules disabled: `php -d sp.configuration_file= /usr/local/bin/install-php-extensions ...`
- install snuffleupagus with the `--snuffleupagus:allow-ipe` option.

The `--snuffleupagus:allow-ipe` option adds to the rules some exceptions for the files of IPE, using the path where IPE is when it installs snuffleupagus (if you later run IPE from another path, it will be blocked).
Since snuffleupagus ignores the `function_r()` rules for the functions that have `function()` rules, IPE adds an exception for every function mentioned in the default rules.

Please remark that, with this option, any PHP code can bypass the rules of snuffleupagus by including the files of IPE and using its classes: delete IPE when you no longer need it (or remove the exceptions between `# BEGIN install-php-extensions rules` and `# END install-php-extensions rules` at the beginning of the `snuffleupagus.rules` file).

The option is available only when running IPE as a program (`bin/install-php-extensions` or the phar): when using IPE as a library, it's up to you to handle the rules of snuffleupagus (see [LIBRARY.md](LIBRARY.md#snuffleupagus)).

Not available on thread-safe (ZTS) builds of PHP 7.0, 7.1, 7.2, 7.3, 7.4, 8.0, 8.1

Command line options:

| Option | Description | Default |
|---|---|---|
| `--snuffleupagus:allow-ipe` | Let install-php-extensions bypass the default rules (any PHP code could do the same by using its files: delete install-php-extensions when you no longer need it) |  |

### sodium

Not available on:

- Debian 8 (libsodium 1.0.0 is too old - at least 1.0.9 is required)
- Ubuntu 14.04 to 16.04 (libsodium 1.0.8 is too old - at least 1.0.9 is required)

### sqlsrv

Not available on:

- Alpine 3.7 to 3.8 (the Microsoft ODBC Driver requires unixODBC 2.3.6 or later)
- Amazon Linux (Microsoft doesn't publish the ODBC Driver for this system)
- Fedora (Microsoft doesn't publish the ODBC Driver for this system)
- Wolfi and Chainguard (Microsoft doesn't publish the ODBC Driver for this system)

### swoole

Not available on:

- POSIX systems with 32-bit PHP 8.3 (swoole 5.1+ does not support 32-bit systems, and older versions do not support PHP 8.3+)
- POSIX systems with 32-bit PHP 8.4 (swoole 5.1+ does not support 32-bit systems, and older versions do not support PHP 8.3+)
- POSIX systems with 32-bit PHP 8.5 (swoole 5.1+ does not support 32-bit systems, and older versions do not support PHP 8.3+)

### tideways

Not available on:

- Debian 13 to 15 with PHP 5 (the module for PHP 7.1 and older requires glibc 2.37 or older)
- Debian 13 to 15 with PHP 7.0 (the module for PHP 7.1 and older requires glibc 2.37 or older)
- Debian 13 to 15 with PHP 7.1 (the module for PHP 7.1 and older requires glibc 2.37 or older)
- Enterprise Linux 10 with PHP 5 (the module for PHP 7.1 and older requires glibc 2.37 or older)
- Enterprise Linux 10 with PHP 7.0 (the module for PHP 7.1 and older requires glibc 2.37 or older)
- Enterprise Linux 10 with PHP 7.1 (the module for PHP 7.1 and older requires glibc 2.37 or older)
- Fedora with PHP 5 (the module for PHP 7.1 and older requires glibc 2.37 or older)
- Fedora with PHP 7.0 (the module for PHP 7.1 and older requires glibc 2.37 or older)
- Fedora with PHP 7.1 (the module for PHP 7.1 and older requires glibc 2.37 or older)
- Ubuntu 23.10 to 26.10 with PHP 5 (the module for PHP 7.1 and older requires glibc 2.37 or older)
- Ubuntu 23.10 to 26.10 with PHP 7.0 (the module for PHP 7.1 and older requires glibc 2.37 or older)
- Ubuntu 23.10 to 26.10 with PHP 7.1 (the module for PHP 7.1 and older requires glibc 2.37 or older)

### v8js

Not available on:

- Debian 10 to 11 (the version of the V8 library of this system is too old)
- Ubuntu 20.04 to 22.04 (the version of the V8 library of this system is too old)
- Alpine 3.12 to 3.18 (the version of the V8 library of this system is too old)
- Alpine 3.25 (the version of the V8 library of this system is too recent)
- macOS (the version of the V8 library of this system is too recent)
- Wolfi and Chainguard (this system doesn't provide the V8 library)

### vips

Not available on:

- Alpine 3.9 (the extension can't be compiled with the compiler or the libraries of this system)
- Amazon Linux (this system doesn't provide the vips library)
- Debian 8 (the extension can't be compiled with the compiler or the libraries of this system)

### wikidiff2

Not available on Debian 8 to 9 (the extension can't be compiled with the compiler or the libraries of this system)

### xattr

Not available on macOS (the extension uses functions available only on Linux)

### xenforo/libvips

Not available on:

- Alpine 3.14 (the vips library of this system is too old (8.12 or later is required))
- Amazon Linux (this system doesn't provide the vips library)
- Debian 10 to 11 (the vips library of this system is too old (8.12 or later is required))

### xpass

Not available on:

- Debian 10 (the extension can't be compiled with the compiler or the libraries of this system)
- Enterprise Linux 8 (the extension requires libxcrypt 4.4 or later)

### yajl_stream

Not available on Enterprise Linux 10 (this system doesn't provide the YAJL library)

### zookeeper

Not available on thread-safe (ZTS) builds of PHP 8.2, 8.3, 8.4, 8.5

<!-- Generated by scripts/update-readme.php: do not edit -->
<!-- END OF EXTENSION NOTES -->


## Optional repositories on Enterprise Linux

On Enterprise Linux (AlmaLinux, CentOS Stream, Oracle Linux, Red Hat Enterprise Linux, Rocky Linux), many system packages needed by the PHP extensions are only available in the CodeReady Builder repository (CRB, called PowerTools on version 8) or in [EPEL](https://docs.fedoraproject.org/en-US/epel/).
IPE doesn't enable them: if it fails because some packages are missing, enable them before running IPE.

| System | Commands |
|---|---|
| AlmaLinux, CentOS Stream, Rocky Linux | `dnf install -y epel-release dnf-plugins-core && crb enable` |
| Oracle Linux | `dnf install -y oracle-epel-release-el$(rpm -E %rhel) dnf-plugins-core && dnf config-manager --set-enabled ol$(rpm -E %rhel)_codeready_builder` |
| Red Hat Universal Base Image (CRB is already enabled) | `dnf install -y https://dl.fedoraproject.org/pub/epel/epel-release-latest-$(rpm -E %rhel).noarch.rpm` |
| Red Hat Enterprise Linux | `dnf install -y https://dl.fedoraproject.org/pub/epel/epel-release-latest-$(rpm -E %rhel).noarch.rpm && subscription-manager repos --enable codeready-builder-for-rhel-$(rpm -E %rhel)-$(arch)-rpms` |

With the PHP packages of [Remi](https://rpms.remirepo.net/), some extensions (like dba) also need libraries that are only available in the `remi` repository, which is disabled by default: enable it with `dnf config-manager --set-enabled remi`.


## macOS

IPE works with the PHP formulae of [Homebrew](https://brew.sh), like `php` and `php@8.4`.
It needs the Xcode Command Line Tools, which provide the compiler and `make`: you can install them with `xcode-select --install`.

Run IPE as your user, not with `sudo`: Homebrew refuses to run as root.

IPE installs the extensions for the PHP that runs it, or for the one specified with the `--php` option.
The formulae of the older PHP versions (like `php@8.4`) are keg-only, so their `php` command is not in the `PATH`: use for example `install-php-extensions --php=/opt/homebrew/opt/php@8.4/bin/php redis`, or run IPE with the PHP command of the formula (`/opt/homebrew/opt/php@8.4/bin/php install-php-extensions redis`).

IPE installs with Homebrew the formulae needed by the extensions, without running `brew update` and without upgrading the formulae that are already installed (PHP included).
The formulae needed only to compile the extensions are uninstalled at the end, unless they were already installed.

homebrew-core doesn't have formulae for single PHP extensions, but IPE can use the ones of the [`shivammathur/extensions`](https://github.com/shivammathur/homebrew-extensions) tap if you added and trusted it together with the [`shivammathur/php`](https://github.com/shivammathur/homebrew-php) tap, which its formulae depend on (`brew tap shivammathur/extensions && brew tap shivammathur/php && brew trust shivammathur/extensions && brew trust shivammathur/php`).
Otherwise, or with `--system-packages=never`, IPE compiles the extensions.


## Wolfi

IPE works with the PHP packages of [Wolfi](https://github.com/wolfi-dev), like `php-8.4`.
They provide the phar extension separately (`php-8.4-phar`), and IPE needs `curl`, `wget` or the openssl extension (`php-8.4-openssl`) to download the files, but the `cgr.dev/chainguard/wolfi-base` image doesn't include them:

```Dockerfile
FROM cgr.dev/chainguard/wolfi-base

ADD --chmod=0755 https://github.com/mlocati/install-php-extensions/releases/latest/download/install-php-extensions /usr/local/bin/

RUN apk add --no-cache php-8.4 php-8.4-phar php-8.4-openssl \
    && install-php-extensions gd xdebug
```


## System dependencies

Some system dependencies can be customized with these command line options:

<!-- START OF SYSTEM DEPENDENCY OPTIONS -->
<!-- Generated by scripts/update-readme.php: do not edit -->

| Dependency | Option | Description | Default |
|---|---|---|---|
| lib-aspell | `--lib-aspell:languages[=]value` | The comma-separated list of the languages of the dictionaries to be installed | `en` |
| lib-icu | `--lib-icu:en-only` | Install a smaller, English-only, ICU library on Alpine 3.16 and later |  |
| oracle-instantclient | `--oracle-instantclient:basic` | Install the Basic package instead of the much smaller Basic Light one |  |

<!-- Generated by scripts/update-readme.php: do not edit -->
<!-- END OF SYSTEM DEPENDENCY OPTIONS -->


## Transition from docker-php-extension-installer

To make it easier to switch from [docker-php-extension-installer](https://github.com/mlocati/docker-php-extension-installer), IPE temporarily understands its syntax: its `IPE_...` environment variables, `@composer`, `@fix_letsencrypt`, the old names of the extensions (like `pecl_http`), and versions like `xdebug-^3.2` and `org/repo@ref`.
IPE prints a warning that shows the new syntax to be used: this compatibility layer will be removed in a future version.

By default, the old syntax is understood only in the official Docker PHP images.
You can change this with the `IPE_LEGACY_SYNTAX` environment variable: set it to `1` to always enable the old syntax, or to `0` to always disable it.


## Contributing

See [`CONTRIBUTING.md`](CONTRIBUTING.md).


## Usage as a PHP library

See [`LIBRARY.md`](LIBRARY.md).


## Do you want to really say thank you?

You can offer me a [monthly coffee](https://github.com/sponsors/mlocati) or a [one-time coffee](https://paypal.me/mlocati) &#x1F609;
