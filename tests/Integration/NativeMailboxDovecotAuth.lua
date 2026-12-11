-- Disposable auth fixture; no daemon configuration consumes this in production.
local unix = require("socket.unix")
local create = type(unix) == "table" and unix.stream or unix
local codes = dovecot.auth

local function decision(address, password, lookup)
    if type(address) ~= "string" or type(password) ~= "string" or
        #address < 1 or #address > 254 or (not lookup and #password < 1) or #password > 4096 then
        return "D"
    end
    local peer = assert(create())
    local ok, result = pcall(function()
        assert(peer:settimeout(4))
        assert(peer:connect("/run/sitecritter-mail-auth-rehearsal/authority.sock"))
        assert(peer:send((lookup and "R" or "A") .. "\n" .. tostring(#address) .. "\n" .. tostring(#password) .. "\n" .. address .. password))
        return assert(peer:receive(1))
    end)
    peer:close()
    if not ok then return "T" end
    return result
end

function auth_password_verify(request, password)
    local ok, result = pcall(decision, request.user, password, false)
    if ok and result == "A" then
        return codes.PASSDB_RESULT_OK, {}
    elseif ok and result == "D" then
        return codes.PASSDB_RESULT_PASSWORD_MISMATCH, ""
    end
    return codes.PASSDB_RESULT_INTERNAL_FAILURE, "Private mailbox authority is temporarily unavailable"
end

function auth_userdb_lookup(request)
    local scope_ok, fields = pcall(dofile, "/run/sitecritter-mail-auth-rehearsal/delivery-userdb.lua")
    if not scope_ok or type(fields) ~= "table" then
        return codes.USERDB_RESULT_INTERNAL_FAILURE, "Private mailbox routing is unavailable"
    end
    local ok, result = pcall(decision, request.user, "", true)
    if ok and result == "A" then
        return codes.USERDB_RESULT_OK, fields
    elseif ok and result == "D" then
        return codes.USERDB_RESULT_USER_UNKNOWN, ""
    end
    return codes.USERDB_RESULT_INTERNAL_FAILURE, "Private mailbox routing is temporarily unavailable"
end
