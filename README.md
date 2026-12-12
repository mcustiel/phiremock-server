# Phiremock Server

Phiremock is a mocker and stubber of HTTP services. It allows software developers to mock HTTP requests and set up responses to avoid calling real services during development, and is particularly useful during acceptance testing when expected HTTP requests can be mocked and verified. Any HTTP service (e.g., REST services) can be mocked and stubbed with Phiremock.

Phiremock is heavily inspired by [WireMock](http://wiremock.org/), but does not force you to have a Java installation in your PHP development environment. The full functionality of Phiremock is detailed in the following list:
* Allows to mock HTTP requests based on method, headers, URL, body content and form fields.
* Allows to match expectations using several comparison functions.
* REST interface to configure expectations.
* Stateful and stateless mocking through scenarios.
* Network latency simulation.
* Prioritizable expectations for cases in which more than one expectation matches the request. If no priorities were set, the first matching expectation is returned.
* Allows to verify how many times a request was made.
* Allows to load default expectations from JSON files in a directory tree.
* Proxy requests to another URL as they are received.
* Fill the response body using data from the request.
* Integration with Codeception through [phiremock-codeception-extension](https://github.com/mcustiel/phiremock-codeception-extension) and [phiremock-codeception-module](https://github.com/mcustiel/phiremock-codeception-module).
* Client with a nice API supporting all functionalities: [phiremock-client](https://github.com/mcustiel/phiremock-client).

[![Version](https://img.shields.io/packagist/v/mcustiel/phiremock-server)](https://packagist.org/packages/mcustiel/phiremock-server)
[![Build Status](https://scrutinizer-ci.com/g/mcustiel/phiremock-server/badges/build.png?b=master)](https://scrutinizer-ci.com/g/mcustiel/phiremock-server/build-status/master)
[![Scrutinizer Code Quality](https://scrutinizer-ci.com/g/mcustiel/phiremock-server/badges/quality-score.png?b=master)](https://scrutinizer-ci.com/g/mcustiel/phiremock-server/?branch=master)
[![Packagist Downloads](https://img.shields.io/packagist/dm/mcustiel/phiremock-server)](https://packagist.org/packages/mcustiel/phiremock-server)

## Requirements

- PHP 8.2 or newer for the published 2.x release line. The current development branch requires PHP 8.3 or newer.
- `ext-json` and `ext-dom`.
- Composer.
- Optional: `ext-pcntl` to handle system signals and allow graceful shutdown with `SIGTERM`.

The default proxy client uses ReactPHP's HTTP component, which is installed automatically. A custom PSR-18-compatible client can be supplied through a factory as described in [Overwriting the factory class](#overwriting-the-factory-class).

## Installation

### Default installation through Composer

```json
    "require-dev": {
        "mcustiel/phiremock-server": "^2.0"
    }
```
Phiremock Server uses ReactPHP's HTTP client by default, so no additional HTTP client dependency is required. If you need a different client, you can provide a PSR-18-compatible client through the factory as described below.

## Running

Execute `./vendor/bin/phiremock`.

### Command line arguments

* **--ip|-i <interface>** - Network interface where to listen for HTTP connections. Default: 0.0.0.0
* **--port|-p <port>** - Port where to listen for HTTP connections. Default: 8086
* **--expectations-dir|-e <directory-name>** - Directory where to search for predefined static expectations. Default: [HOME_PATH]/.phiremock/expectations
* **--config-path|-c <directory>** - Directory in which to search for the configuration file. When provided, only `.phiremock` or `.phiremock.dist` in that directory is used, and startup fails if neither exists. Default: search the locations listed in [Configuration](#configuration).
* **--factory-class|-f <fully-qualified-class-name>** - Factory class to use to create the objects needed by Phiremock Server. Default: the internal factory class.
* **--certificate|-t <path-to-certificate-file>** - Certificate file to enable Phiremock to listen for secure connections (HTTPS).
* **--certificate-key|-k <path-to-certificate-key-file>** - Path to the certificate key.
* **--certificate-passphrase|-s <passphrase>** - Passphrase to use if the certificate is encrypted.
* **--debug|-d** - Flag to activate the debug mode.

**Note:** Static expectations saved in files are very useful if you use Phiremock in your development environment. For testing, it can be more useful to set up expectations on the fly.

**Note:** When a certificate is added, Phiremock Server will only listen for secure connections.

## Configuration
You can statically specify Phiremock Server's configuration in the .phiremock file. It looks as follows:

```php
<?php return [
    'port'             => 8086,
    'ip'               => '0.0.0.0',
    'expectations-dir' => $_SERVER['HOME'] . '/.phiremock/expectations',
    'debug'            => false,
    'factory-class'    => '\\My\\Namespace\\FactoryClass',
    'certificate'      => null,
    'certificate-key'  => null,
    'certificate-passphrase' => null,
];
```

This file will be searched as follows; the first one found is used:
1. PROJECT_ROOT_DIR/.phiremock (if installed under /vendor)
2. PROJECT_ROOT_DIR/.phiremock.dist (if installed under /vendor)
3. PHIREMOCK_ROOT_DIR/.phiremock (if pulled standalone)
4. PHIREMOCK_ROOT_DIR/.phiremock.dist (if pulled standalone)
5. $CWD/.phiremock
6. $CWD/.phiremock.dist
7. $HOME/.phiremock/config
8. .phiremock (uses PHP's include path)
9. .phiremock.dist (uses PHP's include path)

**Note:** The command line arguments take precedence over the options in the config file, so they will override them if provided.

### Request body size limit

Phiremock Server rejects requests whose declared `Content-Length` exceeds PHP's `post_max_size` setting. The response is HTTP `413` with a JSON body:

```
HTTP/1.1 413 Payload Too Large
Content-Type: application/json
Connection: close

{"error":"Request body exceeds the configured size limit"}
```

The limit comes from PHP's `post_max_size` setting and is not a Phiremock-specific configuration option. Requests without a declared, numeric `Content-Length` are not rejected by this check.

### Overwriting the factory class

Phiremock Server uses ReactPHP's HTTP client for proxying by default, so no extra configuration is needed. You can provide a custom PSR-18-compatible client by extending Phiremock Server's factory class:

```php
<?php
namespace My\Namespace;

use Mcustiel\Phiremock\Server\Factory\Factory;
use Psr\Http\Client\ClientInterface;

class FactoryWithCustomClient extends Factory
{
    public function createHttpClient(): ClientInterface
    {
        return new My\Namespace\Psr18Client();
    }
}
```
Custom PSR-18 clients are adapted to the asynchronous proxy path and may block the event loop while a request is in progress. If your client provides a native asynchronous implementation, override `createAsyncHttpClient()` instead and return an instance of `Mcustiel\Phiremock\Server\Utils\AsyncHttpClientInterface`.

Then provide the fully qualified class name to Phiremock Server using the command line options or the configuration file.

Other factory methods can be overridden in the same class, including `createLogger()`, `createExpectationStorage()`, `createRequestStorage()`, `createScenarioStorage()`, `createHttpServer()`, and `createRequestsRouter()`. This is the supported extension point for replacing server internals.

**Note:** This will only work if Phiremock is installed through Composer, since it will use the same vendor folder and autoloader as your project. This also applies if you pull the Phiremock repository and extend its composer.json file.

## How does it work?

Phiremock will allow you to create a stubbed version of some external service your application needs to communicate with. That can be used to avoid calling the real application during development or to set up responses to expected requests. To do this, you need to trick your application into requesting the Phiremock server when in the development or testing stage.

### Set up your application's configuration

First of all you need to set up the config for the different environments for your application. For instance:

```json
    // config/production.json
    {
        "external_service": "https://service.example.com/v1/"
    }
```

```json
    // config/development.json
    {
        "external_service": "http://localhost:8080/example_service_dev/"
    }
```

```json
    // config/acceptance.json
    {
        "external_service": "http://localhost:8080/example_service_test/"
    }
```

### Configure expectations

Then, using Phiremock's REST interface, expectations can be configured, specifying the response to send for a given request. A REST expectation resource for Phiremock looks like this:

```json
{
    "version": "2",
    "scenarioName": null,
    "on": {
        "scenarioStateIs": null,
        "method": { "isSameString": "GET" },
        "url": { "matches": "~^/images/~"},
        "body": null,
        "headers" : null,
        "formData": null
    },
    "then": {
        "delayMillis": 100,
        "newScenarioState": null,
        "response": {
            "statusCode": 200,
            "body": "phiremock.base64:__BASE64_ENCODED_IMAGE__",
            "headers": { "Content-Type": "image/x-icon" }
        }
    },
    "priority": 0
}
```

The same format can be used in expectation files saved in the directory tree specified by the **--expectations-dir** argument of the CLI. For Phiremock Server to be able to load them, each file should have a `.json` extension. For instance: `match-all-images.json` for the previous example.

Expectation files are loaded recursively and symbolic links are followed. The `.json` extension check is case-insensitive. Invalid JSON or invalid expectation content causes startup to fail. File-based expectations are kept as the static baseline and restored by `POST /__phiremock/reset`.

## Features

### Create an expectation
To create the previous response programmatically, use the following:

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "on": {
        "method": { "isSameString": "GET" },
        "url": { "isEqualTo" : "/example_service/some/resource" }
    },
    "then": {
        "response": {
            "statusCode": 200,
            "body": "{\"id\": 1, \"description\": \"I am a resource\"}",
            "headers": {
                "Content-Type": "application/json"
            }
        }
    }
}
```

### Defaults and version selection

- `version` is optional. When it is omitted, Phiremock Server uses the V1 expectation format; use `"version": "2"` for the format documented here.
- Omitting `then` produces an empty response with status `200`. In V1, omitting `response` and `proxyTo` has the same effect.
- `statusCode` defaults to `200` when `then.response` is present without a status.
- `priority` defaults to `0`; higher values take precedence.
- `delayMillis` defaults to `0` (no delay).
- A response `body` can be a JSON object or array; Phiremock encodes it as JSON before sending it.

### Validation and error responses

A successful `POST /__phiremock/expectations` returns HTTP `201` with:

```json
{"result": "OK"}
```

Invalid JSON, unknown expectation or condition options, invalid matchers, invalid regular expressions, and invalid `statusCode`, `priority`, or `delayMillis` values are rejected with HTTP `500`:

```json
{"result": "ERROR", "details": ["..."]}
```

Scenario configuration is validated too: `scenarioStateIs` and `newScenarioState` require `scenarioName`, and `newScenarioState` requires the current `scenarioStateIs` in the same expectation. `PUT /__phiremock/scenarios` returns HTTP `400` when `scenarioName` or `scenarioState` is missing, or when the JSON body is invalid.

### Send base64-encoded expectation payloads

`POST /__phiremock/expectations` and `PUT /__phiremock/scenarios` accept a base64-encoded JSON body when the request includes `Content-Encoding: base64`. Phiremock decodes the body before parsing the JSON. Phiremock clients use this mechanism to send payloads that may contain binary data.

### Clear expectations
After a test runs, all previously configured expectations can be deleted so they don't affect the execution of the next test:

```
DELETE /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
```

### List all expectations
If, for some reason, you want to list all created expectations, a convenient endpoint is provided:

```
GET /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host

```

### Verify amount of requests
To know how many times a request was sent to Phiremock Server, for instance to verify after a feature execution in a test, there is an endpoint:

```
POST /__phiremock/executions HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "request": {
        "method": "GET",
        "url": {
            "isEqualTo" : "/example_service/some/resource"
        }
    }
}
```

The response contains the number of recorded requests matching the filter:

```json
{"count": 3}
```

An empty request body counts every recorded request. The filter uses the same request conditions as an expectation; it may use the V1 or V2 format and does not require a response section.

### Search executed requests
To search the recorded requests:

```
PUT /__phiremock/executions HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "request": {
        "method": "GET",
        "url": {
            "isEqualTo" : "/example_service/some/resource"
        }
    }
}
```

The response is a JSON array containing the matching requests. Each entry includes the request method, URL as received by the server, headers, cookies, and body:

```json
[
    {
        "method": "GET",
        "url": "/example_service/some/resource",
        "headers": {
            "Host": ["your.phiremock.host"]
        },
        "cookies": [],
        "body": ""
    }
]
```

An empty request body lists every recorded request. The filter supports the same formats as the count endpoint.

### Reset requests log
To reset the requests counter to 0, Phiremock Server also provides an endpoint:

```
DELETE /__phiremock/executions HTTP/1.1
Host: your.phiremock.host
```

### Reset Phiremock to its initial state
This call clears the request log and the scenarios, deletes all configured expectations, and restores the static expectations loaded at startup.

```
POST /__phiremock/reset HTTP/1.1
Host: your.phiremock.host
```

## Cool stuff

### Web GUI
Phiremock Server includes a small web GUI available at:

```
GET /__phiremock/gui HTTP/1.1
Host: your.phiremock.host
```

The GUI lets you create expectations, delete expectations, list expectations, search executed requests, and clean the requests log from a browser. It is useful if you are using Phiremock to mock external services during development or in a staging environment.

### Send binary body in response
Binary content can also be sent as a response body by encoding it as base64 in the expectation JSON.

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "on": {
        "method": { "isSameString": "GET" },
        "url": { "isEqualTo" : "/example_service/photo.jpg" }
    },
    "then": {
        "response": {
            "statusCode": 200,
            "body": "phiremock.base64:HERE_THE_BASE64_ENCODED_IMAGE",
            "headers": {
                "Content-Type": "image/jpeg"
            }
        }
    }
}
```

### Priorities
Phiremock accepts multiple expectations that can match the same request. If no priorities are set, it will match the first expectation created, but if you need to give high priority to some request, you can do it easily.

Suppose you have the following two expectations configured:

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "on": {
        "method": { "isSameString": "GET" },
        "url": { "isEqualTo": "/example_service/some/resource"}
    },
    "then": {
        "response": {
            "statusCode": 200,
            "body": "<resource id=\"1\" description=\"I am a resource\"/>",
            "headers": { "Content-Type": "text/xml" }
        }
    }
}
```

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "on": {
        "method": { "isSameString": "GET" },
        "url": { "isEqualTo": "/example_service/some/resource"},
        "headers": {
            "Accept": {"isEqualTo": "application/json"}
        }
    },
    "then": {
        "response": {
            "statusCode": 200,
            "body": "{\"id\": 1, \"description\": \"I am a resource\"}",
            "headers": { "Content-Type": "application/json" }
        }
    },
    "priority": 10
}
```

In the previous example, both expectations will match a request with URL equal to `/example_service/some/resource` and method `GET`. However, Phiremock will give higher priority to the one with the Accept header equal to `application/json`.
The default priority for an expectation is 0; the higher the number, the higher the priority.

### Stateful behaviour
If you want to simulate a behaviour of the service in which a response depends on a state that was set in a previous request, you can use scenarios to create a stateful behaviour.

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "scenarioName": "saved",
    "on": {
        "scenarioStateIs": "Scenario.START",
        "method": { "isSameString": "POST" },
        "url": { "isEqualTo": "/example_service/some/resource"},
        "body": {"isEqualTo": "{\"id\": \"1\", \"name\": \"resource\"}"},
        "headers": {
            "Accept": {"isEqualTo": "application/json"}
        }
    },
    "then": {
        "newScenarioState": "RESOURCE_SAVED",
        "response": {
            "statusCode": 201,
            "body": "{\"id\": \"1\", \"name\": \"resource\"}",
            "headers": { "Content-Type": "application/json" }
        }
    }
}
```

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "scenarioName": "saved",
    "on": {
        "scenarioStateIs": "RESOURCE_SAVED",
        "method": { "isSameString": "POST" },
        "url": { "isEqualTo": "/example_service/some/resource"},
        "body": {"isEqualTo": "{\"id\": \"1\", \"name\": \"resource\"}"},
        "headers": {
            "Accept": {"isEqualTo": "application/json"}
        }
    },
    "then": {
        "response": {
            "statusCode": 409,
            "body": "Resource with id = 1 was already created"
        }
    }
}
```

In this case, the first time Phiremock Server receives a request matching the expectation, the first expectation will match and it will change the state of the `saved` scenario. From the second execution of the same request onwards, the second expectation will be matched.
If you want to go back to the initial state after the second call, just add `"newScenarioState": "Scenario.START"` to the `then` section.

To reset all scenarios to the initial state (Scenario.START), use this endpoint:

```
DELETE /__phiremock/scenarios HTTP/1.1
Host: your.phiremock.host
```

To define a scenario state at any time:

```
PUT /__phiremock/scenarios HTTP/1.1
Host: your.phiremock.host

{
    "scenarioName": "saved",
    "scenarioState": "Scenario.START"
}
```

### Network latency simulation
If you want to test how your application handles, for instance, a timeout, you can make Phiremock delay the response as follows.

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "on": {
        "method": { "isSameString": "GET" },
        "url": { "isEqualTo": "/example_service/some/resource"},
        "headers": {
            "Accept": {"isEqualTo": "application/json"}
        }
    },
    "then": {
        "delayMillis": 30000,
        "response": {
            "statusCode": 200
        }
    }
}
```
This will cause Phiremock Server to wait 30 seconds before sending the response. `delayMillis` must be a non-negative integer and also applies to proxied responses.

### Proxy
It could be the case that a mock is not needed for a certain call. For this specific case, Phiremock provides a proxy feature that will pass the received request unmodified to a configured URI and return the real response from it. It can be configured as follows:

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "on": {
        "method": { "isSameString": "POST" },
        "url": { "isEqualTo": "/example_service/some/resource"},
        "headers": {
            "Accept": {"isEqualTo": "application/json"}
        }
    },
    "then": {
        "proxyTo": "http://your.real.service/some/path/script.php"
    }
}
```

In this case, Phiremock will send the received request to `http://your.real.service/some/path/script.php` and return its response.

Proxy responses are buffered in memory by ReactPHP's HTTP client and are limited to 16 MiB by default. The proxy client uses a 10-second connection timeout and a 30-second total request timeout.

The proxy target must be an absolute HTTP or HTTPS URL. The proxy client:

- does not follow upstream redirects; `3xx` responses are returned to the caller,
- preserves upstream error responses (`4xx` and `5xx`) instead of replacing them,
- removes connection-specific and forwarding-related headers (`Connection`, `Keep-Alive`, `Proxy-Authenticate`, `Proxy-Authorization`, `TE`, `Trailer`, `Transfer-Encoding`, `Upgrade`, `Host`, and `Content-Length`) before forwarding the request.

`delayMillis` and `newScenarioState` can be combined with `proxyTo`.

### Compare JSON objects and arrays
Phiremock supports strict equality comparison of JSON objects and arrays.
The comparison is structural, so differences in indentation or spacing do not matter. Object key order does not matter, but array element order does.

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "on": {
        "method": { "isSameString": "GET" },
        "body": { "isSameJsonObject": "{\"some\": \"json\", \"here\": [1, 2, 3]}"},
        "headers": {
            "Content-Type": {"isEqualTo": "application/json"}
        }
    },
    "then": {
        "response": {
            "statusCode": 201,
            "body": "{\"id\": 1}"
        }
    }
}
```

### JSON Path Conditions
Phiremock allows filtering requests by checking values in specific JSON paths in the request body. This is particularly useful when you need to match requests based on nested JSON structures:
```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json
{
    "version": "2",
    "on": {
        "method": { "isSameString": "POST" },
        "url": { "isEqualTo": "/api/users" },
        "jsonPath": {
            "user.address.zipCode": { "isEqualTo": "12345" },
            "user.phones.0.value": { "isEqualTo": "+1234567890" }
        }
    },
    "then": {
        "response": {
            "statusCode": 201,
            "body": "Created"
        }
    }
}
```
In this example, Phiremock will check if the request body contains a JSON object with path `user.address.zipCode` equal to `"12345"` and path `user.phones.0.value` equal to `"+1234567890"`. The `jsonPath` condition supports all the standard [matchers](#condition-matchers). You can use `jsonPath` together with other request conditions like method, URL, headers, etc. to create more specific matches. The path notation uses dot syntax to navigate through the JSON structure, including array access where numeric indices are specified directly in the path (e.g. `phones.0.value` to access the first element of the phones array).

`jsonPath` is available only in V2 expectations. Paths are split on `.`; each segment must be an object key or a numeric array index. Wildcards, bracket notation, and recursive-descent paths are not supported, and object keys containing dots cannot be addressed. The request body must contain valid JSON, and a path whose value is `null` is treated as missing.

### Generate response based on request data
It could happen that you want to make your response dependent on data you receive in your request. For these cases you can use regular expression matching for the request URL and/or body, and access the subpattern matches from your response body specification using `${body.matchIndex}` or `${url.matchIndex}` notation. Replacement placeholders are expanded only for conditions that use the `matches` matcher on `url` or `body`.

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "on": {
        "method": { "isSameString": "GET" },
        "url": {"matches": "~^/example_service/(\\w+)/?id=(\\d+)~"},
        "body": { "matches": "~\\{\"name\" : \"([^\"]+)\"\\}~" },
        "headers": {
            "Content-Type": {"isEqualTo": "application/json"}
        }
    },
    "then": {
        "response": {
            "statusCode": 200,
            "body": "The resource is ${url.1}, the id is ${url.2} and the name is ${body.1}",
            "headers": {"X-id": "id is ${url.2}"}
        }
    }
}
```

Also retrieving data from multiple matches is supported:


```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "on": {
        "method": { "isSameString": "GET" },
        "url": {"matches": "~/peoples-brothers-list/json~"},
        "body": { "matches": "%\"name\"\\s*:\\s*\"([^\"]*)\",\\s*\"brothers\"\\s*:\\s*(\\d+)%" },
        "headers": {
            "Content-Type": {"isEqualTo": "application/json"}
        }
    },
    "then": {
        "response": {
            "statusCode": 200,
            "body": "${body.1} has ${body.2} brothers, ${body.1.2} has ${body.2.2} brothers, ${body.1.3} has ${body.2.3} brothers"
        }
    }
}
```

This is also supported for generating the proxy URL, as shown in the following example:

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "on": {
        "method": { "isSameString": "GET" },
        "url": {"matches": "~^/example_service/(\\w+)~"},
        "headers": {
            "Content-Type": {"isEqualTo": "application/json"}
        }
    },
    "then": {
        "proxyTo": "https://some.other.service/path/${url.1}"
    }
}
```

### Conditions based on form data
For requests encoded with `application/x-www-form-urlencoded` and specifying this content type in the headers, Phiremock Server is capable of executing conditions on the values of the form fields.

```
POST /__phiremock/expectations HTTP/1.1
Host: your.phiremock.host
Content-Type: application/json

{
    "version": "2",
    "on": {
        "method": { "matches": "~POST|PUT~" },
        "url": {"isEqualTo": "/login-form-handler"},
        "formData": {
            "username": {"isEqualTo": "the_username"},
            "password": {"isEqualTo": "the_password"}
        }
    },
    "then": {
        "response": {
            "statusCode": 200,
            "body": "Login successful"
        }
    }
}
```

### Backwards compatibility
Phiremock Server still supports expectations in the format of Phiremock V1. This should make your migration from Phiremock v1 to Phiremock v2 (phiremock-server + phiremock-client) easier.

V1 expectations do not support `jsonPath`; use `"version": "2"` for JSON path conditions. The condition matchers can still be used in V1 request conditions.

```json
{
    "scenarioName": "potato",
    "scenarioStateIs": "Scenario.START",
    "newScenarioState": "tomato",
    "request": {
        "method": "GET",
        "url": {
            "isEqualTo": "/some/thing"
        },
        "headers": {
            "Content-Type": {
                "isEqualTo": "text/plain"
            }
        }
    },
    "response": {
        "statusCode": 200,
        "body": "Hello world!",
        "headers": {
            "Content-Type": "text/plain"
        }
    },
    "priority": 1
}
```

## Appendix

### Matching semantics

- `url` matches the request path, query string, and fragment. The scheme and host are not included.
- The URL is compared as a single string, so query-string order matters for exact and case-insensitive string matchers.
- Header names are matched case-insensitively. Multiple values for the same header are joined with `,` before matching.
- `contains` and `isEqualTo` are case-sensitive; `isSameString` is case-insensitive; `matches` uses PCRE regular expressions, including their delimiters.
- When matching raw string values (`method`, `url`, `body`, `headers`, or `formData`), JSON matchers require valid JSON; invalid JSON does not match.

### Condition matchers

All matchers can be used with `method`, `url`, `body`, `headers`, `formData`, and `jsonPath` conditions. JSON matchers are intended for JSON bodies and values read through `jsonPath`.

#### `contains`

Checks that the compared value contains the configured string, case-sensitively.

| Configured value | Compared value | Matches? | Reason |
| --- | --- | --- | --- |
| `potato` | `/api/potato/salad` | Yes | The value contains `potato`. |
| `potato` | `potato` | Yes | An exact value also contains the substring. |
| `potato` | `/api/Potato/salad` | No | The comparison is case-sensitive. |
| `potato` | `/api/tomato` | No | The substring is absent. |

#### `isEqualTo`

Checks that the compared value is strictly equal to the configured value, case-sensitively.

| Configured value | Compared value | Matches? | Reason |
| --- | --- | --- | --- |
| `/api/users` | `/api/users` | Yes | Values are identical. |
| `/api/users` | `/api/Users` | No | Case differs. |
| `/api/users` | `/api/users/` | No | Trailing slash differs. |
| `/api/users` | `/api/users?page=1` | No | Query string differs. |

`isEqualTo` also compares types, so the number `1` does not equal the string `"1"` when used with `jsonPath`.

#### `isSameString`

Checks that the compared value equals the configured value, ignoring case.

| Configured value | Compared value | Matches? | Reason |
| --- | --- | --- | --- |
| `GET` | `GET` | Yes | Values are identical. |
| `GET` | `get` | Yes | Case is ignored. |
| `GET` | `Get` | Yes | Case is ignored. |
| `GET` | `POST` | No | Values differ. |
| `GET` | `GET ` | No | Trailing whitespace differs. |

#### `matches`

Checks the compared value against a PCRE regular expression. Delimiters and anchors are part of the pattern.

| Configured pattern | Compared value | Matches? | Reason |
| --- | --- | --- | --- |
| `~^/api/users/\d+$~` | `/api/users/42` | Yes | Fully matches the pattern. |
| `~^/api/users/\d+$~` | `/api/users/7` | Yes | Fully matches the pattern. |
| `~^/api/users/\d+$~` | `/api/users/abc` | No | `abc` is not numeric. |
| `~^/api/users/\d+$~` | `/v1/api/users/42` | No | The start anchor does not match. |
| `~^/api/users/\d+$~` | `/api/users/42/details` | No | The end anchor does not match. |

#### `isSameJsonObject`

Checks that the compared JSON is structurally equal to the configured JSON. Object key order and whitespace do not matter; array order, value types, and the set of keys do. String values are case-sensitive.

| Configured JSON | Compared value | Matches? | Reason |
| --- | --- | --- | --- |
| `{"name":"potato","enabled":true}` | `{"name":"potato","enabled":true}` | Yes | Values are equal. |
| `{"name":"potato","enabled":true}` | `{"enabled":true,"name":"potato"}` | Yes | Object key order differs. |
| `{"name":"potato","enabled":true}` | `{"name":"potato","enabled":"true"}` | No | `true` and `"true"` have different types. |
| `{"name":"potato","enabled":true}` | `{"name":"potato"}` | No | A key is missing. |
| `{"name":"potato","enabled":true}` | `{"name":"potato","enabled":true,"extra":1}` | No | An extra key is present. |

#### `jsonContains`

Checks that the compared JSON contains the configured JSON as a subset. Extra object keys are allowed; configured arrays and objects must exist with the same container type, and leaf values are compared strictly by type and value. String leaves are case-sensitive.

| Configured JSON | Compared value | Matches? | Reason |
| --- | --- | --- | --- |
| `{"user":{"roles":{"admin":true}}}` | `{"user":{"name":"potato","roles":{"admin":true,"editor":true}}}` | Yes | The configured subset is present. |
| `{"user":{"roles":{"admin":true}}}` | `{"user":{"roles":{"admin":true}}}` | Yes | Values are equal. |
| `{"user":{"roles":{"admin":true}}}` | `{"user":{"roles":{"editor":true}}}` | No | The `admin` key is missing. |
| `{"user":{"roles":{"admin":true}}}` | `{"user":{"roles":{"admin":"true"}}}` | No | `true` and `"true"` have different types. |
| `{"user":{"roles":{"admin":true}}}` | `{"user":{"roles":["admin"]}}` | No | An object was configured but an array was received. |

For configured arrays, elements must be present at the same indexes: `{"roles":["admin","editor"]}` matches `{"roles":["admin","editor","viewer"]}` but not `{"roles":["admin","viewer"]}`.

### See also

* Phiremock Client: https://github.com/mcustiel/phiremock-client
* Phiremock Codeception Extension: https://github.com/mcustiel/phiremock-codeception-extension
* Examples in tests: https://github.com/mcustiel/phiremock-server/tree/master/tests/acceptance

### Contributing:

Just submit a pull request. Don't forget to run tests and php-cs-fixer first, and write documentation.

### Thanks to:

* Denis Rudoi ([@drudoi](https://github.com/drudoi))
* Henrik Schmidt ([@mrIncompetent](https://github.com/mrIncompetent))
* Nils Gajsek ([@linslin](https://github.com/linslin))
* Florian Levis ([@Gounlaf](https://github.com/Gounlaf))

And everyone who submitted their Pull Requests.
