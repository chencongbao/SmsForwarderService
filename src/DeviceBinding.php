<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Http\Request;

final class DeviceBinding
{
    // Host applications may still have the former account binding route cached.
    public function bind(Request $request)
    {
        return response()->noContent(410);
    }
}
