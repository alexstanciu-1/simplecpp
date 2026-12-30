function has_js(value:dynamic, key:string):bool {
    return count(value) == 1 && !empty(value) && value.has(key);
}
