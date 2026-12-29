# EcommitMessengerSupervisorBundle

The EcommitMessengerSupervisorBundle bundle (for Symfony) manages [Messenger component](https://symfony.com/doc/current/components/messenger.html)
with [Supervisor](http://supervisord.org).


![Tests](https://github.com/e-commit/messenger-supervisor-bundle/workflows/Tests/badge.svg)


Available features :
* Start Supervisor programs (workers)
* Stop Supervisor programs (workers)
* Show Supervisor programs (workers) status
* Show Supervisor programs (workers) status with Nagios format
* After worker failure :
    * Stop Supervisor program (can be disabled)
    * Send email (can be disabled)
    * Log an error with the exception, when the program is stopped or an email is sent (Symfony Messenger
      only logs a warning when the message will be retried)


## Installation ##

Install the bundle with Composer : In your project directory, execute the following command :

```bash
$ composer require e-commit/messenger-supervisor-bundle
```

> **_NOTE:_** Before version 1.7.0, this package was named `ecommit/messenger-supervisor-bundle` (same code and PHP
> namespace): replace it with `e-commit/messenger-supervisor-bundle` in your `composer.json`.

Enable the bundle in the `config/bundles.php` file for your project :

```php
return [
    //...
    Ecommit\MessengerSupervisorBundle\EcommitMessengerSupervisorBundle::class => ['all' => true],
    //...
];
```

In Supervisor configuration enable the API and add your workers (See the [Supervisor doc](http://supervisord.org) for more details):

```ini
;eg in /etc/supervisor/conf.d/myconf.conf
[inet_http_server]
port = 127.0.0.1:9001
username = user
password = 123

[program:program_async]
command=php /path/to/your/app/bin/console messenger:consume async
process_name=%(program_name)s_%(process_num)02d
numprocs=1
autostart=true
autorestart=true
user=ubuntu

;You can define others programs (workers) :
;[program:program_async2]
;command=php /path/to/your/app/bin/console messenger:consume async2
;process_name=%(program_name)s_%(process_num)02d
;numprocs=2
;autostart=true
;autorestart=true
;user=ubuntu
```

Configure Messenger (See the [doc](https://symfony.com/doc/current/messenger.html) for more details) and 
Mailer (See the [doc](https://symfony.com/doc/current/mailer.html) for more details).

In your project, add the configuration file `config/packages/ecommit_messenger_supervisor.yaml` :

```yaml
ecommit_messenger_supervisor:
    supervisor:
        #Supervisor API configuration
        host: '127.0.0.1' #IP address - Required
        username: user #Username - Not required - Default value: null
        password: 123 #Password - Not required - Default value: null
        #port: 9001 #Port - Not required - Default value: 9001
        #timeout: 3600 #API timeout (in seconds) - Not required - Default value: 3600

    #Transports / Programs configuration :
    #Mapping "Messenger transport name" -> "Supervisor program name (group name)"
    transports:
        async: program_async #async = Messenger transport name | program_async = Supervisor program (group) name
        #Or you can set options :
        #async:
        #   program: program_async #Supervisor program (group) name - Required
        #   failure:
        #       stop_program: always #Stop program after failure - Not required - Available values: "always", "will-not-retry" (only if the message cannot be retried), "never" - Default value : "always"
        #       send_mail: always #Send mail after failure - Not required - Available values: "always", "will-not-retry" (only if the message cannot be retried), "never" - Default value : "always"
        #       include_message_in_mail: true #Include the message in the email (see "Sensitive data") - Not required - Default value : true
        #       include_message_in_log: false #Include the message in the context of the error log (see "Sensitive data") - Not required - Default value : false

        #You can define others programs :
        #async2: program_async2

    #Mailer configuration
    mailer:
        from: from@domain.com #Sender - Required if at least one transport can send an email (send_mail option other than "never")
        to: to@domain.com #Recipient - Required if at least one transport can send an email (send_mail option other than "never")
        #You can use multiple recipients:
        #to: ['to1@domain.com', 'to2@domain.com']
        #subject: "[Supervisor][<server>][<program>] Error" #Subject - Not required - Default value : "[Supervisor][<server>][<program>] Error"
        #<program> is replaced by Supervisor program (group) name
        #<server> is replaced by server name

    #Priority of the listener of the worker failure event (WorkerMessageFailedEvent) - Not required - Default value : 10
    #Must be lower than 100, the priority of the Symfony listener that decides whether the message will be retried:
    #otherwise, the bundle always considers that the message will not be retried (wrong log, and the "will-not-retry"
    #values of the stop_program and send_mail options behave like "always")
    #failure_event_priority: 10
```

> **_NOTE:_** The `supervisor.timeout` option (maximum time without response from the Supervisor API) also applies when
> the bundle stops the program after a failure: if Supervisor does not respond, the worker is blocked, and the log and
> the email are delayed, until this timeout. The `ecommit:supervisor` command does not wait for the end of the start
> and stop operations (it polls the status of the programs), so a value such as 30 is enough, unless your application
> calls `Supervisor::startProgram()` or `Supervisor::stopProgram()` with `$wait = true` (default value).


## Email ##

The failure email is sent directly with the transports of the Symfony Mailer, without Messenger, even if your
application routes the emails (`Symfony\Component\Mailer\Messenger\SendEmailMessage`) to an asynchronous transport:
otherwise, the email could stay in the queue, for example when the worker of this queue belongs to the stopped program.
The listeners of the Mailer events (`MessageEvent`, `SentMessageEvent`, `FailedMessageEvent`), such as the `envelope`
and `headers` options of the Mailer or the DKIM and S/MIME signers, are still applied. If the sending fails, the email
is not retried: the failure is logged as an `error` (see "Logs").

To send the failure email with the `mailer` service of your application (through Messenger if the emails are routed to
an asynchronous transport, as before version 1.8.0):

```yaml
services:
    ecommit_messenger_supervisor.mailer: '@mailer'
```

> **_WARNING:_** Only if you change the default behavior and send the failure email with the `mailer` service
> (`'@mailer'` above). By default, the failure email is sent without Messenger and cannot create a loop. With
> `'@mailer'`, if the transport of the emails is managed by the bundle with a `stop_program` option other than
> `always`, an SMTP failure can create an endless loop: the failure email of a failed email is queued, fails in
> turn and creates a new failure email (one per attempt with `send_mail: always`: the queue keeps growing). Keep the
> default value (`stop_program: always`) for this transport: the program is stopped after the first failure.


## Logs ##

The bundle logs in the `ecommit_messenger_supervisor` channel (with MonologBundle). The channel is created by the bundle:
you can use it in the `channels` option of your handlers without declaring it in `monolog.channels`.

After a worker failure, when the bundle stops the program or sends an email, it logs an `error` with the exception
(context: `class`, `message_id`, `transport`, `program`, `program_stopped`, `will_retry`, `error`, `exception`, and
`message` with the `include_message_in_log: true` option).
Symfony Messenger only logs a `warning` when the message will be retried: with a `fingers_crossed` handler using
`action_level: error`, the failure would not be written in the logs otherwise.

> **_NOTE:_** If your application also sends its Monolog errors by email in the environment of the workers, each
> failure sends two emails (the bundle email and the Monolog email). Choose one of them: use the `send_mail: never`
> option (if all the transports use it, the `mailer` configuration is not required) or do not send the Monolog errors
> by email in the environment of the workers.

> **_WARNING:_** If your application sends its Monolog errors by email through Messenger in the environment of the
> workers (the `symfony_mailer` handler uses the `mailer` service: the emails go through Messenger when
> `SendEmailMessage` is routed to an asynchronous transport), an SMTP failure can create an endless loop: each failed
> email is logged, the log sends a new email, which fails in turn. Symfony Messenger already logs a `critical` when it
> gives up an email. If the transport of the emails is managed by the bundle with a `stop_program` option other than
> `always`, the bundle also logs an `error` at each attempt where it sends an email: the queue keeps growing. Keep the
> default value (`stop_program: always`) for the transport of the emails, or send the emails without Messenger in the
> environment of the workers (`framework.mailer.message_bus: false`).

Example: write the logs of the bundle in a dedicated file

```yaml
monolog:
    handlers:
        messenger_supervisor:
            type: rotating_file
            path: '%kernel.logs_dir%/messenger_supervisor.log'
            level: info
            channels: ['ecommit_messenger_supervisor']
```

> **_NOTE:_** Before version 1.8.0, the bundle logged in the `app` channel and did not log the failure as an `error`.


## Sensitive data ##

In the email, the message is serialized with `json_encode`: only its public properties are shown (or the result of
`jsonSerialize()` if the message implements `JsonSerializable`). In the log, the message is normalized by your
formatter (Monolog does the same, except that it uses `__toString()` if the message has this method).

By default, the message is included in the email (`include_message_in_mail: true`) but not in the log
(`include_message_in_log: false`), like in the Symfony Messenger logs. You can change these options for each transport.

The error messages and the stack traces (in the email, and in the log if your formatter includes them) may contain
sensitive data too.

To control what is shown:
* Implement `JsonSerializable` in your message to choose the data shown (in the email and in the log)
* Override the email template in `templates/bundles/EcommitMessengerSupervisorBundle/Email/failure.html.twig`
  (the `include_message` variable contains the value of the `include_message_in_mail` option; the `message_id` and
  `will_retry` variables contain the id of the message in the transport and whether the message will be retried)
* Or use your own email builder: create a service implementing
  `Ecommit\MessengerSupervisorBundle\Mailer\ErrorEmailBuilderInterface` (or extending
  `Ecommit\MessengerSupervisorBundle\Mailer\ErrorEmailBuilder`) and set its id in the
  `ecommit_messenger_supervisor.error_email_builder_service` parameter:

```yaml
parameters:
    ecommit_messenger_supervisor.error_email_builder_service: App\Mailer\MyErrorEmailBuilder
```

> **_NOTE:_** The `include_message_in_mail` option is used by the default template and by the default email builder.
> If you override the template or use your own email builder, you must take the option into account.


## Usage ##

```bash
#Start a program
php bin/console ecommit:supervisor start program_async
#Start multiple programs
php bin/console ecommit:supervisor start program_async program_async2
#Start all programs
php bin/console ecommit:supervisor start  all


#Stop a program
php bin/console ecommit:supervisor stop program_async
#Stop many programs
php bin/console ecommit:supervisor stop program_async program_async2
#Stop all programs
php bin/console ecommit:supervisor stop  all


#Get status on a single program
php bin/console ecommit:supervisor status program_async
#Get status on multiple programs
php bin/console ecommit:supervisor status program_async program_async2
#Get status on all programs
php bin/console ecommit:supervisor status all
#Use can use Nagios format
php bin/console ecommit:supervisor status all --nagios
```

You can also use the `Ecommit\MessengerSupervisorBundle\Supervisor\Supervisor` service :

```php
use Ecommit\MessengerSupervisorBundle\Supervisor\Supervisor;

class MyClass
{
    protected $supervisor;
    
    public function __construct(Supervisor $supervisor) //Supervisor service is injected
    {
        $this->supervisor = $supervisor;
    }

    public function myMethod(): void
    {
        //$this->supervisor->startProgram('program_async');
        //$this->supervisor->stopProgram('program_async');
        //$status = $this->supervisor->getProgramsStatus(['program_async']);
    }
}
```

## License ##

This bundle is available under the MIT license. See the complete license in the *LICENSE* file.
