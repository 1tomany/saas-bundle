<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ error.getTitle }}</title>
  </head>
  <body>
    <main>
      <h1>{{ error.getStatus }} {{ error.getTitle }}</h1>
      <p>
        {{ error.getMessage }}
      </p>
    </main>
  </body>
</html>
