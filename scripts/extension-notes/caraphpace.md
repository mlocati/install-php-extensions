CaraPHPace is a commercial product: this extension is the loader that runs the PHP files protected by its encoder.
To download it you need an account with an active subscription (or trial), and an access token that you can create at https://caraphpace.dev/account.

IPE reads the access token from the `CARAPHPACE_TOKEN` environment variable. In a `Dockerfile`, provide it with a build secret, so that it's not stored in the image:

```Dockerfile
RUN --mount=type=secret,id=caraphpace_token,env=CARAPHPACE_TOKEN \
    install-php-extensions caraphpace
```

```sh
docker build --secret id=caraphpace_token,env=CARAPHPACE_TOKEN .
```

There are loaders only for the latest patch release of every supported PHP version (for example, 8.5.14 but not 8.5.13), and for macOS on ARM64 only.
