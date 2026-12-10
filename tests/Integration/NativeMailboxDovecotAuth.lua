-- Disposable auth fixture; no daemon configuration consumes this in production.
local unix = require("socket.unix")
local create = type(unix) == "table" and unix.stream or unix
local codes = dovecot.auth

local function decision(address, password)
    if type(address) ~= "string" or type(password) ~= "string" or
        #address < 1 or #address > 254 or #password < 1 or #password > 4096 then
        return "D"
    end
    local peer = assert(create())
    local ok, result = pcall(function()
        assert(peer:settimeout(4))
        assert(peer:connect("/run/sitecritter-mail-auth-rehearsal/authority.sock"))
        assert(peer:send(tostring(#address) .. "\n" .. tostring(#password) .. "\n" .. address .. password))
        return assert(peer:receive(1))
    end)
    peer:close()
    if not ok then return "T" end
    return result
end

function auth_password_verify(request, password)
    local ok, result = pcall(decision, request.user, password)
    if ok and result == "A" then
        return codes.PASSDB_RESULT_OK, {}
    elseif ok and result == "D" then
        return codes.PASSDB_RESULT_PASSWORD_MISMATCH, ""
    end
    return codes.PASSDB_RESULT_INTERNAL_FAILURE, "Private mailbox authority is temporarily unavailable"
end
