"""Expected effects for the nullable_collection_places CLI modes."""


def outcomes(*, installed=False):
    # Native owner containers use std::optional. Installed records use the
    # compiler's checked carrier protocol for the same five missing values.
    absent = b'carrier_no_value\n' if installed else b'bad optional access\n'
    return [
        (0, b'KV20:30:5:new', b''),
        (1, b'KV', b'carrier_no_value\n'),
        (1, b'', b'carrier_no_value\n'),
        (1, b'V10', b'sequence_index_out_of_range\n'),
        (0, b'KVV31:5:old-new:20', b''),
        (1, b'K', b'carrier_no_value\n'),
        (0, b'17', b''),
        (1, b'CN', b'carrier_no_value\n'),
        (0, b'22:30:13:10', b''),
        (1, b'22:30:13:10KV', b'carrier_no_value\n'),
        (1, b'KM10', b'carrier_no_value\n'),
        (0, b'changed:original:42:original', b''),
        (1, b'old', b'carrier_no_value\n'),
        (1, b'changed:original:original', b'carrier_no_value\n'),
        (0, b'12:1:1:E', b''),
        (1, b'NH:', b'carrier_no_value\n'),
        (0, b'IVI90:T97IV:I90', b''),
        (1, b'IV', b'carrier_no_value\n'),
        (0, b'KTKFCF', b''),
        (0, b'FFCF', b''),
        (0, b'00140w1x', b''),
        (1, b'', b'carrier_no_value\n'),
        (1, b'00', b'carrier_no_value\n'),
        (0, b'a0b4cxFT65535', b''),
        (1, b'', b'carrier_no_value\n'),
        (1, b'a0', b'carrier_no_value\n'),
        (0, b'OK21KPN4:42:4', b''),
        (1, b'', absent),
        (1, b'OK', absent),
        (0, b'0516k6l66', b''),
        (1, b'05', absent),
        (1, b'0516k6', absent),
        (0, b'4444', b''),
        (0, b'M42:42:N7', b''),
        (1, b'M', b'carrier_no_value\n'),
        (0, b'M4', b''),
        (1, b'CN', absent),
    ]
