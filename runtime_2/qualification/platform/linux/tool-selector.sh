#!/usr/bin/env bash
# Consumer needs only the supplied SDK, the authored fixture and shell utilities.
set -euo pipefail
sdk=$(realpath "${1:?expected relocated SDK}")
fixture=$(realpath "${2:?expected Invoice fixture}")
launcher=(env -i "PATH=${3-}" "$sdk/scpp")
wire='{"Number":"A","CustomerName":"Ada","Items":[]}'
for profile in debug release; do
    flags=()
    if [[ $profile == release ]]; then flags+=(--release); fi
    mkdir "invoice $profile"
    (
        cd "invoice $profile"
        cp -r "$fixture" source
        publish() { "${launcher[@]}" build source "${flags[@]}"; }
        package=$(publish)
        initial=$(readlink source/generated)
        cp "$package/module.json" baseline
        # The receipt must name the relocated entry point, even when the SDK path has spaces.
        php="$sdk/host-tools/bin/php"
        if [[ -n ${3-} ]]; then php=$(command -v php); fi
        env -i PATH= "$php" -n -r '
            $receipt = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR)["provenance"];
            if ($receipt["executable"] !== $argv[2] || $receipt["executable_digest"] !== hash_file("sha256", $argv[2])) exit(1);
        ' "source/${initial%/out}/state.json" "$sdk/scpp-selector"
        [[ $(publish) == "$package" && $(readlink source/generated) == "$initial" ]]
        cp source/selection.phs original
        sed 's/, CustomerName//' original > source/selection.phs
        [[ $(publish) == "$package" ]]
        changed=$(readlink source/generated)
        [[ $initial != "$changed" ]]
        if cmp -s baseline "$package/module.json"; then exit 1; fi
        cp "$package/module.json" edited
        sed -i 's/Number/Missing/' source/selection.phs
        if publish 2>diagnostic; then exit 1; fi
        grep -F 'No selectable public field Missing' diagnostic
        [[ $(readlink source/generated) == "$changed" ]]
        cmp edited "$package/module.json"
        cp original source/selection.phs
        [[ $(publish) == "$package" ]]
        cmp baseline "$package/module.json"
        cp -rL "$package" archive
        mv source retired
        mkdir client
        cat >client/module.json <<'JSON'
{"name":"consumer","general_api":true,"sources":["main.phs"],"dependencies":{"runtime":{"modules":["json"]},"installed_invoice":{"path":"../archive"}}}
JSON
        cat >client/main.phs <<'PHS'
$args = cli_arguments();
$input string = $args[1];
$json string = encode_invoice_selected_wire($input);
echo $json;
PHS
        product=$("${launcher[@]}" build client "${flags[@]}")
        [[ $(env -i PATH= "$product" "$wire") == "$wire" ]]
        sha256sum archive/*/*.a "$product"
        echo "$profile offline selector reuse, rollback, exact restoration and detached client passed"
    )
done
