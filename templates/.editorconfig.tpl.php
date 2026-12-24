# editorconfig.org

root = true

[*]
charset = utf-8
end_of_line = lf
indent_size = 4
indent_style = space
insert_final_newline = true
trim_trailing_whitespace = true

[{*.css,*.html,*.html.twig,*.js,*.json,*.mjml,*.mjs,*.xml}]
indent_size = 2

[{*.json,*.jsonc,*.jsonl}]
insert_final_newline = false

[*.md]
trim_trailing_whitespace = false

[composer.json]
indent_size = 4
