def check(limit: int) -> int:
    i: int = 0
    total: int = 0
    while i < limit:
        i += 1
        if i == 3:
            break
        if i == 1:
            continue
        total += i
    else:
        total += 7
    return total
return check(0)+check(1)+check(2)+check(3)
